<?php

namespace App\Actions\Contracts;

use App\Actions\Clients\RefreshClientLifecycle;
use App\Actions\Dues\GenerateDues;
use App\Actions\Milestones\CreateMilestones;
use App\Actions\Timeline\TimelineWriter;
use App\Data\ContractInput;
use App\Enums\ClientEventType;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Models\Contract;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CreateContract
{
    public function __construct(
        private readonly ResolveContractAttributes $attributes,
        private readonly StoreContractAttachment $storeAttachment,
        private readonly GenerateDues $generateDues,
        private readonly CreateMilestones $createMilestones,
        private readonly RecordCurrentPeriod $recordCurrentPeriod,
        private readonly TimelineWriter $timeline,
        private readonly RefreshClientLifecycle $lifecycle,
        private readonly SaveContractLines $lines,
    ) {}

    public function handle(User $actor, ContractInput $input): Contract
    {
        $attributes = $this->attributes->handle($actor, $input);
        $attachment = $input->attachment !== null
            ? $this->storeAttachment->handle($input->attachment)
            : [];

        try {
            return DB::transaction(function () use ($actor, $attributes, $attachment, $input): Contract {
                $contract = Contract::query()->create([
                    ...$attributes,
                    ...$attachment,
                    'status' => ContractStatus::Active,
                ]);

                // What is billed: the lines given, or one line carrying the whole amount.
                $this->lines->handle($contract, $input->lines ?? [[
                    'description' => $contract->displayName(),
                    'quantity' => 1,
                    'unit_amount_cents' => $contract->amount_cents,
                ]], $actor, creating: true);

                $this->timeline->record(ClientEventType::ContractCreated, $contract->client_id, $contract, [
                    'type' => $contract->displayName(),
                    'amount_cents' => $contract->amount_cents,
                    'cycle' => strtolower($contract->cycle->label()),
                    'starts_on' => $contract->starts_on->toDateString(),
                    'existing' => $input->currentPeriod !== null,
                ]);

                if ($contract->type === ContractType::CustomProject) {
                    $this->createMilestones->handle($contract, $input->milestones);
                } else {
                    // An existing subscription's current period started before today, where the
                    // dues engine never looks: record it first, then generate as usual.
                    if ($input->currentPeriod !== null) {
                        $this->recordCurrentPeriod->handle(
                            $actor,
                            $contract,
                            $input->currentPeriod,
                            $input->paidBeforeCents,
                            $input->paidBeforeOn,
                        );
                    }

                    $this->generateDues->forContract($contract);
                }

                if ($contract->client_id !== null) {
                    $this->lifecycle->handle($contract->client_id);
                }

                return $contract;
            });
        } catch (Throwable $exception) {
            if (isset($attachment['attachment_path'])) {
                Storage::disk('local')->delete($attachment['attachment_path']);
            }

            throw $exception;
        }
    }
}
