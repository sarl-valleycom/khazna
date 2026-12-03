<?php

namespace App\Actions\Services;

use App\Actions\Clients\RefreshClientLifecycle;
use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\DeadlineStatus;
use App\Enums\ServiceEndReason;
use App\Enums\ServiceStatus;
use App\Enums\ServiceTransition;
use App\Models\Service;
use App\Models\ServiceDeadline;
use App\Models\ServiceStatusChange;
use App\Models\User;
use App\Support\AlgerianDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves a service through its life (architecture 4.1): start, go live, suspend, resume, end,
 * reactivate. Each move keeps a status-history row and writes one timeline event. Ending
 * also settles what bills the service, as the person chose (EndServiceBilling).
 */
class ChangeServiceStatus
{
    public function __construct(
        private readonly TimelineWriter $timeline,
        private readonly RecordStatusChange $history,
        private readonly EndServiceBilling $billing,
        private readonly RefreshClientLifecycle $lifecycle,
        private readonly ProvisionService $provision,
    ) {}

    /**
     * @param  User|null  $actor  Null for the nightly job applying a scheduled end (REN-07).
     * @param  array<string, string|null>  $deadlineDates  Provider dates asked when it goes live (DL-01).
     * @return array{canceled: list<int>, amended: list<int>, kept: list<int>} What happened to the contracts billing it, when ending.
     */
    public function handle(
        ?User $actor,
        Service $service,
        ServiceTransition $transition,
        ?string $effectiveOn = null,
        ?string $reason = null,
        ?ServiceEndReason $endReason = null,
        bool $cancelContract = true,
        ?int $replacedBy = null,
        array $deadlineDates = [],
    ): array {
        $today = AlgerianDate::today();
        $date = $effectiveOn !== null ? CarbonImmutable::parse($effectiveOn, 'Africa/Algiers')->startOfDay() : $today;
        $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

        if ($date->gt($today)) {
            throw ValidationException::withMessages(['effective_on' => __('This date cannot be in the future.')]);
        }

        if ($transition->needsReason() && $reason === null) {
            throw ValidationException::withMessages(['reason' => __('Say why.')]);
        }

        if ($transition === ServiceTransition::End) {
            if ($endReason === null) {
                throw ValidationException::withMessages(['end_reason' => __('Choose why the service ends.')]);
            }

            if (($endReason === ServiceEndReason::Replaced) !== ($replacedBy !== null)) {
                throw ValidationException::withMessages(['end_reason' => __('Use "Replace" to end a service in favour of a new one.')]);
            }
        }

        return DB::transaction(function () use ($actor, $service, $transition, $date, $today, $reason, $endReason, $cancelContract, $replacedBy, $deadlineDates): array {
            $service = Service::query()->with('serviceType')->lockForUpdate()->findOrFail($service->id);
            $from = $service->status;

            if (! $transition->allowedFrom($from)) {
                throw ValidationException::withMessages(['transition' => __('A service that is :status cannot do that.', ['status' => mb_strtolower($from->label())])]);
            }

            // The history reads forward: a change cannot be dated before the previous one. The
            // one exception is a bare order recorded after the work began (it was ordered by
            // then at the latest), so the order date follows. History rows are never edited.
            $last = ServiceStatusChange::query()->where('service_id', $service->id)->latest('id')->first();

            $lastOn = $last?->effective_on->toDateString();

            // Calendar days, compared as text: the dates carry different time zones.
            if ($last !== null && $lastOn <= $today->toDateString() && $date->toDateString() < $lastOn) {
                if ($last->from_status !== null || $last->to_status !== ServiceStatus::Pending) {
                    throw ValidationException::withMessages(['effective_on' => __('Its last change was on :date. Choose that date or a later one.', [
                        'date' => $last->effective_on->format('d M Y'),
                    ])]);
                }

                $service->ordered_on = $date;
            }

            $to = $transition->target();
            $service->fill(match ($transition) {
                ServiceTransition::Start => ['started_on' => $date->toDateString()],
                ServiceTransition::Activate => [
                    'activated_on' => $date->toDateString(),
                    'warranty_until' => $service->warranty_until?->toDateString() ?? ($service->serviceType?->warranty_months
                        ? $date->addMonthsNoOverflow($service->serviceType->warranty_months)->toDateString()
                        : null),
                ],
                ServiceTransition::Suspend => ['suspended_on' => $date->toDateString()],
                ServiceTransition::Resume => ['suspended_on' => null],
                ServiceTransition::End => [
                    'ended_on' => $date->toDateString(),
                    'end_reason' => $endReason,
                    'replaced_by_service_id' => $replacedBy,
                    'scheduled_end_on' => null,
                    'scheduled_end_reason' => null,
                ],
                ServiceTransition::Reactivate => [
                    'activated_on' => $date->toDateString(),
                    'suspended_on' => null,
                    'ended_on' => null,
                    'end_reason' => null,
                    'replaced_by_service_id' => null,
                ],
            });
            $service->status = $to;
            $service->save();

            // An ended service has nothing left to renew at a provider: its pending deadlines
            // close, so they are never reported missed, and a reactivation asks for new dates.
            if ($transition === ServiceTransition::End) {
                ServiceDeadline::query()->where('service_id', $service->id)->pending()->get()
                    ->each(fn (ServiceDeadline $deadline): bool => $deadline->forceFill([
                        'status' => DeadlineStatus::Closed,
                        'handled_on' => $date->toDateString(),
                        'handled_by' => $actor?->id,
                        'handled_note' => __('Closed: the service ended.'),
                    ])->save());
            }

            $this->history->handle($service, $from, $to, $date, $actor, $reason, $endReason);

            [$occurredAt, $precision] = TimelineWriter::fromDate($date);
            $payload = array_filter([
                'name' => $service->name,
                'kind' => $service->kind->value,
                'from' => $from->value,
                'to' => $to->value,
                'reason' => $reason,
                'end_reason' => $endReason?->value,
                'successor' => $replacedBy !== null ? Service::query()->whereKey($replacedBy)->value('name') : null,
            ], fn (mixed $value): bool => $value !== null);

            $this->timeline->record(
                $replacedBy !== null ? ClientEventType::ServiceReplaced : $transition->event(),
                $service->client_id,
                $service,
                $payload,
                occurredAt: $occurredAt,
                precision: $precision,
                serviceId: $service->id,
                actor: $actor,
            );

            if ($transition === ServiceTransition::Activate || $transition === ServiceTransition::Reactivate) {
                $this->provision->handle($service, $deadlineDates);
            }

            $outcome = ['canceled' => [], 'amended' => [], 'kept' => []];

            // A replaced service hands its lines to its successor (ReplaceService) before ending.
            if ($to === ServiceStatus::Ended && $replacedBy === null) {
                $outcome = $this->billing->handle($actor, $service, $date, $cancelContract);
            }

            $this->lifecycle->handle($service->client_id);

            return $outcome;
        });
    }
}
