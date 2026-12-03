<?php

namespace App\Actions\Contracts;

use App\Actions\Services\SetMailboxCount;
use App\Enums\ContractType;
use App\Enums\ServiceKind;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Service;
use App\Models\User;
use App\Support\AlgerianDate;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Brings a contract's lines to the given list: new lines are added, missing ones stop being
 * billed today (their row stays), changed ones are updated. Then the amount is re-synced.
 * Returns what changed for the caller's single contract.amended event, or null.
 *
 * Changing the quantity of an email line on a client's contract changes the service's
 * mailbox count too (BIL-08).
 */
class SaveContractLines
{
    public function __construct(
        private readonly SyncContractAmount $sync,
        private readonly SetMailboxCount $mailboxes,
    ) {}

    /**
     * @param  list<array{id?: int|null, service_id?: int|null, description?: string|null, quantity: int, unit_amount_cents: int}>  $lines
     * @return array{lines: array{added: list<string>, removed: list<string>, changed: list<string>}, amount: array{0: int, 1: int}}|null
     */
    public function handle(Contract $contract, array $lines, ?User $actor = null, bool $creating = false): ?array
    {
        $today = AlgerianDate::today();

        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => __('A contract needs at least one line.')]);
        }

        /** @var Collection<int, ContractItem> $current */
        $current = ContractItem::query()
            ->where('contract_id', $contract->id)
            ->current($today)
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $services = $this->services($contract, $lines);
        $before = $contract->amount_cents;
        $added = $removed = $changed = [];
        $kept = [];
        $mailboxes = [];

        foreach ($lines as $position => $line) {
            $serviceId = isset($line['service_id']) ? (int) $line['service_id'] : null;
            $service = $serviceId === null ? null : $services->get($serviceId);
            $description = trim((string) ($line['description'] ?? ''));
            $description = $description !== '' ? $description : ($service->name ?? '');

            if ($description === '') {
                throw ValidationException::withMessages(["lines.{$position}.description" => __('Describe the line, or choose a service.')]);
            }

            $values = [
                'service_id' => $serviceId,
                'description' => mb_substr($description, 0, 255),
                'quantity' => (int) $line['quantity'],
                'unit_amount_cents' => (int) $line['unit_amount_cents'],
                'position' => $position + 1,
            ];

            $id = isset($line['id']) ? (int) $line['id'] : null;

            if ($id !== null) {
                $item = $current->get($id);

                if ($item === null) {
                    throw ValidationException::withMessages(["lines.{$position}" => __('This line is no longer on the contract. Reload the page.')]);
                }

                $kept[] = $id;
                $previous = self::label($item);
                $quantityChanged = $item->quantity !== $values['quantity'];
                $item->fill($values);

                if ($item->isDirty(['service_id', 'description', 'quantity', 'unit_amount_cents'])) {
                    $changed[] = $previous.' → '.self::label($item);
                }

                $item->save();

                // Only what the client pays follows: a supplier's seats are a cost, not the client's count.
                if ($quantityChanged && $contract->client_id !== null && $service?->kind === ServiceKind::Email) {
                    $mailboxes[$service->id] = $values['quantity'];
                }

                continue;
            }

            $item = ContractItem::query()->create([
                ...$values,
                'contract_id' => $contract->id,
                'starts_on' => ($creating || $contract->starts_on->gt($today) ? $contract->starts_on : $today)->toDateString(),
            ]);
            $added[] = self::label($item);
        }

        foreach ($current->except($kept) as $item) {
            $item->update(['ends_on' => $today->toDateString()]);
            $removed[] = self::label($item);
        }

        // A project's total is its milestones' total: lines can be reworded or re-linked, not repriced.
        if (! $creating && $contract->type === ContractType::CustomProject && SyncContractAmount::total($contract) !== $before) {
            throw ValidationException::withMessages([
                'lines' => __('The lines of a project must still add up to :amount. Its amount changes by rebalancing the milestones.', ['amount' => Money::fromCents($before)->format()]),
            ]);
        }

        $after = $this->sync->handle($contract);

        foreach ($mailboxes as $serviceId => $count) {
            $this->mailboxes->handle($services->get($serviceId), $count, $actor);
        }

        if ($creating || ($added === [] && $removed === [] && $changed === [])) {
            return null;
        }

        return [
            'lines' => ['added' => $added, 'removed' => $removed, 'changed' => $changed],
            'amount' => [$before, $after],
        ];
    }

    /** "Email – example.dz ×25 at 1,200.00 DA", or "Setup fee: 10,000.00 DA". */
    public static function label(ContractItem $item): string
    {
        return $item->quantity > 1
            ? $item->description.' ×'.$item->quantity.' at '.Money::fromCents($item->unit_amount_cents)->format()
            : $item->description.': '.Money::fromCents($item->unit_amount_cents)->format();
    }

    /**
     * The services the lines point to. A client's contract bills only that client's services;
     * a supplier's contract (a cost) can point to any client's service (BIL-07).
     *
     * @param  list<array<string, mixed>>  $lines
     * @return Collection<int, Service>
     */
    private function services(Contract $contract, array $lines): Collection
    {
        $ids = array_values(array_unique(array_filter(array_map(fn (array $line): ?int => isset($line['service_id']) ? (int) $line['service_id'] : null, $lines))));

        if ($ids === []) {
            return collect();
        }

        $services = Service::query()
            ->whereKey($ids)
            ->whereHas('client')
            ->when($contract->client_id !== null, fn ($query) => $query->where('client_id', $contract->client_id))
            ->get()
            ->keyBy('id');

        foreach ($lines as $position => $line) {
            if (isset($line['service_id']) && ! $services->has((int) $line['service_id'])) {
                throw ValidationException::withMessages(["lines.{$position}.service_id" => $contract->client_id !== null
                    ? __('Choose a service of this client.')
                    : __('This service no longer exists.')]);
            }
        }

        return $services;
    }
}
