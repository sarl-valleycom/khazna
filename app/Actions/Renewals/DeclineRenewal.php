<?php

namespace App\Actions\Renewals;

use App\Actions\Contracts\ChangeContractStatus;
use App\Actions\Dues\CancelDue;
use App\Actions\Services\EndContractServices;
use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\ContractStatus;
use App\Enums\RenewalDeclineReason;
use App\Enums\RenewalState;
use App\Models\Contract;
use App\Models\Service;
use App\Models\User;
use App\Support\AlgerianDate;
use App\Support\PaidThrough;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The client will not renew (REN-04, architecture 6). In one step, as the person confirmed:
 * the renewal's due is canceled with the reason, the contract stops (no further dues), and
 * the services only this contract pays for are scheduled to end on the last paid day. The
 * nightly job ends them then (REN-07); until that day the client keeps what they paid for.
 */
class DeclineRenewal
{
    public function __construct(
        private readonly LocateRenewal $locate,
        private readonly CancelDue $cancelDue,
        private readonly ChangeContractStatus $changeStatus,
        private readonly EndContractServices $services,
        private readonly TimelineWriter $timeline,
    ) {}

    /**
     * @return array{ends_on: string, services: list<string>} When the services end, and which.
     */
    public function handle(User $actor, Contract $contract, string $renewalOn, RenewalDeclineReason $reason, ?string $note = null): array
    {
        $note = $note !== null && trim($note) !== '' ? trim($note) : null;

        return DB::transaction(function () use ($actor, $contract, $renewalOn, $reason, $note): array {
            $contract = Contract::query()->lockForUpdate()->findOrFail($contract->id);
            $due = $this->locate->due($contract, $renewalOn);

            // The last day paid for; a contract never paid in Khazna runs to the day before the renewal.
            $paidThrough = PaidThrough::forContract($contract);
            $endsOn = $paidThrough ?? CarbonImmutable::parse($renewalOn, 'Africa/Algiers')->subDay();
            $today = AlgerianDate::today();

            if ($endsOn->toDateString() < $today->toDateString()) {
                $endsOn = $today;
            }

            $services = $this->services->candidates([$contract->id])[$contract->id] ?? [];

            // First on the timeline: the decision, then what it does to the money.
            $this->timeline->record(ClientEventType::RenewalDeclined, $contract->client_id, $due, array_filter([
                'renewal_on' => $renewalOn,
                'reason' => $reason->value,
                'note' => $note,
                'ends_on' => $services !== [] ? $endsOn->toDateString() : null,
                'services' => array_map(fn (Service $service): string => $service->name, $services),
            ], fn (mixed $value): bool => $value !== null && $value !== []), serviceId: count($services) === 1 ? $services[0]->id : null, actor: $actor);

            $due->forceFill([
                'renewal_state' => RenewalState::Declined,
                'renewal_state_at' => AlgerianDate::now(),
                'renewal_decline_reason' => $reason,
            ])->save();

            $why = __('Renewal declined: :reason', ['reason' => mb_strtolower($reason->label())]).($note !== null ? ' ('.$note.')' : '');
            $this->cancelDue->handle($due, $why);

            foreach ($services as $service) {
                $service->forceFill([
                    'scheduled_end_on' => $endsOn->toDateString(),
                    'scheduled_end_reason' => $reason->endReason(),
                ])->save();
            }

            if ($contract->status === ContractStatus::Active || $contract->status === ContractStatus::Paused) {
                $this->changeStatus->handle($contract, ContractStatus::Canceled, $why);
            }

            return [
                'ends_on' => $endsOn->toDateString(),
                'services' => array_map(fn (Service $service): string => $service->name, $services),
            ];
        });
    }
}
