<?php

namespace App\Actions\Deadlines;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\DeadlineKind;
use App\Enums\DeadlineRecurs;
use App\Enums\DeadlineSource;
use App\Enums\DeadlineStatus;
use App\Models\ServiceDeadline;
use App\Models\User;
use App\Support\AlgerianDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A deadline was taken care of at the provider (DL-02): renewed until a new date, which
 * becomes the next deadline for one that recurs. The timeline says so ("Domain renewed at the
 * registrar until 10 Jan 2028"). Renewing an Apple membership renews it for every app on the
 * same team (DL-04).
 */
class HandleDeadline
{
    public function __construct(private readonly TimelineWriter $timeline) {}

    /** @return list<ServiceDeadline> The next deadlines created. */
    public function handle(User $actor, ServiceDeadline $deadline, ?string $nextOn, ?string $note): array
    {
        $note = $note !== null && trim($note) !== '' ? trim($note) : null;
        $next = $nextOn !== null && $nextOn !== '' ? CarbonImmutable::parse($nextOn, 'Africa/Algiers')->startOfDay() : null;

        if ($deadline->recurs === DeadlineRecurs::Yearly && $next === null) {
            throw ValidationException::withMessages(['next_on' => __('Enter the new expiry date.')]);
        }

        if ($next !== null && $next->toDateString() <= $deadline->due_on->toDateString()) {
            throw ValidationException::withMessages(['next_on' => __('The new date must be after :date.', ['date' => $deadline->due_on->format('d M Y')])]);
        }

        return DB::transaction(function () use ($actor, $deadline, $next, $note): array {
            $deadline = ServiceDeadline::query()->with('service')->lockForUpdate()->findOrFail($deadline->id);

            if (! $deadline->status->isPending()) {
                throw ValidationException::withMessages(['next_on' => __('This deadline was already handled or dismissed.')]);
            }

            $team = $deadline->kind === DeadlineKind::StoreMembership && $deadline->service !== null ? TeamMembership::teamId($deadline->service) : null;
            // The one clicked, and the same membership on the team's other apps.
            $all = [$deadline];

            if ($team !== null) {
                $all = [...$all, ...TeamMembership::pendingFor($team)->whereKeyNot($deadline->id)->with('service')->lockForUpdate()->orderBy('id')->get()->all()];
            }

            $created = [];

            foreach ($all as $one) {
                $created[] = $this->handleOne($actor, $one, $next, $note);
            }

            return array_values(array_filter($created));
        });
    }

    private function handleOne(User $actor, ServiceDeadline $deadline, ?CarbonImmutable $next, ?string $note): ?ServiceDeadline
    {
        $successor = null;

        if ($next !== null) {
            $successor = ServiceDeadline::query()->create([
                'service_id' => $deadline->service_id,
                'kind' => $deadline->kind,
                'label' => $deadline->label,
                'due_on' => $next->toDateString(),
                'recurs' => $deadline->recurs,
                'source' => DeadlineSource::Manual,
                'status' => DeadlineStatus::Open,
                'assigned_to' => $deadline->assigned_to,
            ]);
        }

        $deadline->forceFill([
            'status' => DeadlineStatus::Handled,
            'handled_on' => AlgerianDate::todayString(),
            'handled_by' => $actor->id,
            'handled_note' => $note,
            'next_deadline_id' => $successor?->id,
        ])->save();

        $service = $deadline->service;

        $this->timeline->record(ClientEventType::DeadlineHandled, $service?->client_id, $deadline, array_filter([
            'subject' => $service?->kind->label(),
            'phrase' => $deadline->kind->handledPhrase(),
            'until' => $next?->toDateString(),
            'label' => $deadline->label,
            'name' => $service?->name,
            'note' => $note,
        ], fn (mixed $value): bool => $value !== null), serviceId: $deadline->service_id, actor: $actor);

        return $successor;
    }
}
