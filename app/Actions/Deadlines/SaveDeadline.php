<?php

namespace App\Actions\Deadlines;

use App\Enums\DeadlineKind;
use App\Enums\DeadlineRecurs;
use App\Enums\DeadlineSource;
use App\Enums\DeadlineStatus;
use App\Models\Service;
use App\Models\ServiceDeadline;
use App\Support\AlgerianDate;
use Illuminate\Validation\ValidationException;

/** Adding a deadline to a service by hand, or correcting a pending one's date, label or person. */
class SaveDeadline
{
    /**
     * @param  array{kind: string, label?: string|null, due_on: string, recurs?: string|null, assigned_to?: int|null}  $input
     */
    public function create(Service $service, array $input): ServiceDeadline
    {
        $kind = DeadlineKind::from($input['kind']);
        $label = trim((string) ($input['label'] ?? ''));

        if ($kind !== DeadlineKind::Custom && $kind !== DeadlineKind::Certificate
            && ServiceDeadline::query()->where('service_id', $service->id)->where('kind', $kind->value)->pending()->exists()) {
            throw ValidationException::withMessages(['kind' => __('This service already has an open :kind deadline: correct its date instead.', ['kind' => mb_strtolower($kind->label())])]);
        }

        return ServiceDeadline::query()->create([
            'service_id' => $service->id,
            'kind' => $kind,
            'label' => $label !== '' ? $label : $kind->label(),
            'due_on' => $input['due_on'],
            'recurs' => DeadlineRecurs::tryFrom((string) ($input['recurs'] ?? '')) ?? DeadlineRecurs::None,
            'source' => DeadlineSource::Manual,
            'status' => $input['due_on'] < AlgerianDate::todayString() ? DeadlineStatus::Missed : DeadlineStatus::Open,
            'assigned_to' => $input['assigned_to'] ?? null,
        ]);
    }

    /**
     * @param  array{label?: string|null, due_on: string, assigned_to?: int|null}  $input
     */
    public function update(ServiceDeadline $deadline, array $input): ServiceDeadline
    {
        if (! $deadline->status->isPending()) {
            throw ValidationException::withMessages(['due_on' => __('Only a deadline still to handle can be changed.')]);
        }

        $label = trim((string) ($input['label'] ?? ''));

        $deadline->fill([
            'label' => $label !== '' ? $label : $deadline->label,
            'due_on' => $input['due_on'],
            'assigned_to' => $input['assigned_to'] ?? null,
        ]);

        // A missed deadline moved to a later date is open again.
        $deadline->status = $input['due_on'] < AlgerianDate::todayString() ? DeadlineStatus::Missed : DeadlineStatus::Open;
        $deadline->save();

        return $deadline;
    }
}
