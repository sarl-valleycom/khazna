<?php

namespace App\Actions\Services;

use App\Enums\ContractStatus;
use App\Enums\ServiceEndReason;
use App\Enums\ServiceTransition;
use App\Models\ContractItem;
use App\Models\Service;
use App\Models\ServiceStatusChange;
use App\Support\AlgerianDate;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Ends the services whose scheduled end has come (REN-07), on that date and with the reason
 * the declined renewal gave. Run nightly; a service already ended or reactivated is skipped.
 * Ending this way changes no contract: the decline already stopped the billing.
 *
 * A client may change their mind: a service a running contract bills again (a new contract,
 * or the old one active again) keeps going, and its scheduled end is dropped.
 */
class ApplyScheduledEnds
{
    public function __construct(private readonly ChangeServiceStatus $change) {}

    /** @return array{ended: int, kept: int, failed: list<string>} */
    public function handle(?CarbonImmutable $today = null): array
    {
        $today ??= AlgerianDate::today();
        $ended = 0;
        $kept = 0;
        $failed = [];

        $services = Service::query()
            ->live()
            ->whereNotNull('scheduled_end_on')
            ->whereDate('scheduled_end_on', '<=', $today->toDateString())
            ->orderBy('id')
            ->get();

        $billed = $services->isEmpty() ? [] : ContractItem::query()
            ->whereIn('service_id', $services->pluck('id')->all())
            ->current()
            ->whereHas('contract', fn ($query) => $query->whereIn('status', [ContractStatus::Active->value, ContractStatus::Paused->value]))
            ->pluck('service_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $services->each(function (Service $service) use ($today, $billed, &$ended, &$kept, &$failed): void {
            if (in_array($service->id, $billed, true)) {
                $service->forceFill(['scheduled_end_on' => null, 'scheduled_end_reason' => null])->save();
                $kept++;

                return;
            }

            /** @var CarbonImmutable $on */
            $on = $service->scheduled_end_on;
            $date = $on->toDateString();

            // The history reads forward: never before the service's last change.
            $last = ServiceStatusChange::query()->where('service_id', $service->id)->latest('id')->value('effective_on');
            $lastOn = $last !== null ? substr((string) $last, 0, 10) : null;

            if ($lastOn !== null && $lastOn > $date) {
                $date = min($lastOn, $today->toDateString());
            }

            try {
                $this->change->handle(
                    null,
                    $service,
                    ServiceTransition::End,
                    effectiveOn: $date,
                    reason: __('Scheduled end after the client declined the renewal.'),
                    endReason: $service->scheduled_end_reason ?? ServiceEndReason::NotRenewed,
                    cancelContract: false,
                );
                $ended++;
            } catch (ValidationException $exception) {
                $failed[] = $service->name.': '.implode(' ', $exception->validator->errors()->all());
            }
        });

        return ['ended' => $ended, 'kept' => $kept, 'failed' => $failed];
    }
}
