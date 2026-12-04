<?php

namespace App\Actions\Services;

use App\Actions\Contracts\SaveContractLines;
use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\Cycle;
use App\Enums\ServiceKind;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Edits a service. The timeline tells only what matters to the relationship (SVC-10): its
 * name, domain, identifier, plan, mailbox count, who manages it and the supplier. Everything
 * else goes to the audit log only. A new mailbox count is billed too, when the person can
 * change the contract and asked for it (BIL-08).
 */
class UpdateService
{
    private const TRACKED = ['name', 'hostname', 'identifier', 'managed_by', 'supplier'];

    public function __construct(
        private readonly TimelineWriter $timeline,
        private readonly SaveContractLines $lines,
    ) {}

    /**
     * After a new mailbox count, says which subscriptions bill it ("amended") and which still
     * bill the old count ("unchanged": not asked, not this person's to change, or no single
     * line to follow), so the person is told.
     *
     * @param  array<string, mixed>  $attributes  From ServiceAttributes.
     * @return array{amended: list<int>, unchanged: list<int>}
     */
    public function handle(User $actor, Service $service, array $attributes, bool $syncBilling = true): array
    {
        return DB::transaction(function () use ($actor, $service, $attributes, $syncBilling): array {
            $service = Service::query()->lockForUpdate()->findOrFail($service->id);
            $before = $this->tracked($service);
            $service->fill($attributes);
            $service->save();
            $after = $this->tracked($service->refresh());

            $changes = [];

            foreach ($after as $field => $value) {
                if ($before[$field] !== $value) {
                    $changes[$field] = [$before[$field], $value];
                }
            }

            if ($changes !== []) {
                $this->timeline->record(ClientEventType::ServiceChanged, $service->client_id, $service, [
                    'name' => $service->name,
                    'changes' => $changes,
                ], serviceId: $service->id, actor: $actor);
            }

            $previous = $changes['mailbox_count'][0] ?? null;
            $count = $changes['mailbox_count'][1] ?? null;

            return is_int($count) && $service->kind === ServiceKind::Email
                ? $this->billMailboxes($actor, $service, is_int($previous) ? $previous : null, $count, $syncBilling)
                : ['amended' => [], 'unchanged' => []];
        });
    }

    /**
     * The service's per-mailbox line on each of the client's running subscriptions takes the
     * new count. Projects are left alone (their total is their milestones'). When a contract
     * has several lines for the service (say a setup fee and the mailboxes), only the one that
     * was billing the old count follows.
     *
     * @return array{amended: list<int>, unchanged: list<int>}
     */
    private function billMailboxes(User $actor, Service $service, ?int $previous, int $count, bool $syncBilling): array
    {
        $amended = [];
        $unchanged = [];
        $contracts = Contract::query()
            ->where('client_id', $service->client_id)
            ->whereIn('status', [ContractStatus::Active->value, ContractStatus::Paused->value])
            ->where('type', '!=', ContractType::CustomProject->value)
            ->where('cycle', '!=', Cycle::Once->value)
            ->whereHas('items', fn ($query) => $query->where('service_id', $service->id)->current())
            ->orderBy('id')
            ->get();

        foreach ($contracts as $contract) {
            if (! $syncBilling || ! $actor->can('update', $contract)) {
                $unchanged[] = $contract->id;

                continue;
            }

            $items = $contract->items()->current()->get();
            $linked = $items->filter(fn (ContractItem $item): bool => $item->service_id === $service->id);
            $follows = $linked->count() === 1 ? $linked : $linked->filter(fn (ContractItem $item): bool => $item->quantity === $previous);

            if ($follows->count() !== 1) {
                $unchanged[] = $contract->id;

                continue;
            }

            $followId = $follows->sole()->id;
            $lines = array_values($items->map(fn (ContractItem $item): array => [
                'id' => $item->id,
                'service_id' => $item->service_id,
                'description' => $item->description,
                'quantity' => $item->id === $followId ? $count : $item->quantity,
                'unit_amount_cents' => $item->unit_amount_cents,
            ])->all());

            $result = $this->lines->handle($contract, $lines, $actor);

            if ($result !== null) {
                $this->timeline->record(ClientEventType::ContractAmended, $contract->client_id, $contract, [
                    'changes' => ['amount_cents' => $result['amount']],
                    'lines' => $result['lines'],
                ], serviceId: $service->id, actor: $actor);
                $amended[] = $contract->id;
            }
        }

        return ['amended' => $amended, 'unchanged' => $unchanged];
    }

    /**
     * The fields the timeline tells about, as readable values.
     *
     * @return array<string, string|int|null>
     */
    private function tracked(Service $service): array
    {
        $values = [
            'name' => $service->name,
            'hostname' => $service->hostname,
            'identifier' => $service->identifier,
            'managed_by' => $service->managed_by->label(),
            'supplier' => $service->supplier_id === null ? null : Supplier::withTrashed()->whereKey($service->supplier_id)->value('name'),
        ];

        $details = $service->details ?? [];

        foreach ($service->kind->detailsClass()::TRACKED as $field) {
            $value = $details[$field] ?? null;
            $values[$field] = is_int($value) || is_string($value) ? $value : null;
        }

        return array_intersect_key($values, array_flip([...self::TRACKED, ...$service->kind->detailsClass()::TRACKED]));
    }
}
