<?php

namespace App\Actions\Services;

use App\Actions\Contracts\SaveContractLines;
use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\ContractStatus;
use App\Enums\ServiceEndReason;
use App\Enums\ServiceStatus;
use App\Enums\ServiceTransition;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Service;
use App\Models\ServiceType;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A service moves to a new one (cPanel email to Google Workspace, a new app replacing the old
 * one): the successor is created, the lines that billed the old service bill the new one at
 * the same price (so no amount changes), and the old service ends with reason "replaced".
 */
class ReplaceService
{
    public function __construct(
        private readonly CreateService $create,
        private readonly ChangeServiceStatus $changeStatus,
        private readonly SaveContractLines $lines,
        private readonly TimelineWriter $timeline,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  The successor's, from ServiceAttributes.
     * @param  array<string, string|null>  $deadlineDates  The successor's provider dates, by deadline kind.
     */
    public function handle(User $actor, Service $old, ServiceType $type, array $attributes, ServiceStatus $status, ?string $since, bool $moveBilling = true, array $deadlineDates = []): Service
    {
        return DB::transaction(function () use ($actor, $old, $type, $attributes, $status, $since, $moveBilling, $deadlineDates): Service {
            $successor = $this->create->handle($actor, $old->clientOrFail(), $type, $attributes, $status, $since, eventPayload: ['replaces' => $old->name], deadlineDates: $deadlineDates);

            if ($moveBilling) {
                $this->moveLines($actor, $old, $successor);
            }

            $this->changeStatus->handle($actor, $old, ServiceTransition::End, $since, null, ServiceEndReason::Replaced, replacedBy: $successor->id);

            return $successor;
        });
    }

    private function moveLines(User $actor, Service $old, Service $successor): void
    {
        $contracts = Contract::query()
            ->where('client_id', $old->client_id)
            ->whereIn('status', [ContractStatus::Active->value, ContractStatus::Paused->value])
            ->whereHas('items', fn ($query) => $query->where('service_id', $old->id)->current())
            ->orderBy('id')
            ->get();

        foreach ($contracts as $contract) {
            if (! $actor->can('update', $contract)) {
                continue;
            }

            $lines = array_values($contract->items()->current()->get()->map(fn (ContractItem $item): array => $item->service_id === $old->id
                ? ['id' => null, 'service_id' => $successor->id, 'description' => $successor->name, 'quantity' => $item->quantity, 'unit_amount_cents' => $item->unit_amount_cents]
                : ['id' => $item->id, 'service_id' => $item->service_id, 'description' => $item->description, 'quantity' => $item->quantity, 'unit_amount_cents' => $item->unit_amount_cents])
                ->all());

            $amended = $this->lines->handle($contract, $lines, $actor);

            if ($amended !== null) {
                $this->timeline->record(ClientEventType::ContractAmended, $contract->client_id, $contract, [
                    'lines' => $amended['lines'],
                ], serviceId: $successor->id, actor: $actor);
            }
        }
    }
}
