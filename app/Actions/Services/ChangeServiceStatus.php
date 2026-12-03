<?php

namespace App\Actions\Services;

use App\Actions\Clients\RefreshClientLifecycle;
use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\ServiceEndReason;
use App\Enums\ServiceStatus;
use App\Enums\ServiceTransition;
use App\Models\Service;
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
    ) {}

    /**
     * @return array{canceled: list<int>, amended: list<int>, kept: list<int>} What happened to the contracts billing it, when ending.
     */
    public function handle(
        User $actor,
        Service $service,
        ServiceTransition $transition,
        ?string $effectiveOn = null,
        ?string $reason = null,
        ?ServiceEndReason $endReason = null,
        bool $cancelContract = true,
        ?int $replacedBy = null,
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

        return DB::transaction(function () use ($actor, $service, $transition, $date, $reason, $endReason, $cancelContract, $replacedBy): array {
            $service = Service::query()->with('serviceType')->lockForUpdate()->findOrFail($service->id);
            $from = $service->status;

            if (! $transition->allowedFrom($from)) {
                throw ValidationException::withMessages(['transition' => __('A service that is :status cannot do that.', ['status' => mb_strtolower($from->label())])]);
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
                ServiceTransition::Resume => [],
                ServiceTransition::End => [
                    'ended_on' => $date->toDateString(),
                    'end_reason' => $endReason,
                    'replaced_by_service_id' => $replacedBy,
                ],
                ServiceTransition::Reactivate => [
                    'activated_on' => $date->toDateString(),
                    'ended_on' => null,
                    'end_reason' => null,
                    'replaced_by_service_id' => null,
                ],
            });
            $service->status = $to;
            $service->save();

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
