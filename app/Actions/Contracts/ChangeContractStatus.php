<?php

namespace App\Actions\Contracts;

use App\Actions\Clients\RefreshClientLifecycle;
use App\Actions\Dues\CancelOpenFutureDues;
use App\Actions\Dues\GenerateDues;
use App\Actions\Milestones\ReviveMilestoneDues;
use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Models\Contract;
use App\Support\AuditContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChangeContractStatus
{
    public function __construct(
        private readonly CancelOpenFutureDues $cancelDues,
        private readonly GenerateDues $generateDues,
        private readonly ReviveMilestoneDues $reviveMilestones,
        private readonly TimelineWriter $timeline,
        private readonly RefreshClientLifecycle $lifecycle,
    ) {}

    public function handle(Contract $contract, ContractStatus $target, ?string $reason): Contract
    {
        if (! $contract->status->canTransitionTo($target)) {
            throw ValidationException::withMessages([
                'status' => __('A contract cannot move to that status from where it is now.'),
            ]);
        }

        $reason = $reason !== null ? trim($reason) : null;
        $reason = $reason === '' ? null : $reason;

        if ($target !== ContractStatus::Active && $reason === null) {
            throw ValidationException::withMessages([
                'reason' => __('Give a reason for pausing or canceling this contract.'),
            ]);
        }

        DB::transaction(function () use ($contract, $target, $reason): void {
            $previous = $contract->status;

            app(AuditContext::class)->withReason($reason, fn () => $contract->update([
                'status' => $target,
            ]));

            $this->timeline->record(ClientEventType::ContractStatusChanged, $contract->client_id, $contract, [
                'from' => $previous->value,
                'to' => match ($target) {
                    ContractStatus::Active => 'resumed',
                    ContractStatus::Paused => 'paused',
                    ContractStatus::Canceled => 'canceled',
                },
                'reason' => $reason,
            ]);

            if ($target === ContractStatus::Active) {
                if ($contract->type === ContractType::CustomProject) {
                    $this->reviveMilestones->handle($contract);
                } else {
                    $this->generateDues->forContract($contract, revive: true);
                }
            } else {
                $this->cancelDues->handle($contract, (string) $reason);
            }

            // Last, so the timeline reads in order: what changed, then where the client now stands.
            if ($contract->client_id !== null) {
                $this->lifecycle->handle($contract->client_id);
            }
        });

        return $contract->refresh();
    }
}
