<?php

namespace App\Data;

use App\Enums\ContractType;
use App\Enums\CurrentPeriodStatus;
use App\Enums\Cycle;
use App\Http\Requests\Contracts\ContractRequest;
use App\Models\Contract;
use Illuminate\Http\UploadedFile;

final readonly class ContractInput
{
    public function __construct(
        public ContractType $type,
        public ?int $clientId,
        public ?int $supplierId,
        public ?int $categoryId,
        public int $amountCents,
        public string $cycle,
        public string $startsOn,
        public ?string $endsOn,
        public bool $autoRenew,
        public ?string $notes,
        public ?UploadedFile $attachment,
        /** @var list<array{label: string, mode: string, value: int|float|string|null, trigger: string, due_on?: string|null}> */
        public array $milestones = [],
        /** Set for a subscription that existed before Khazna: what happened to its current period. */
        public ?CurrentPeriodStatus $currentPeriod = null,
        public ?int $paidBeforeCents = null,
        public ?string $paidBeforeOn = null,
        /**
         * The contract's lines. Null when only an amount was sent: a new contract then gets one
         * line for it, and an existing one changes its single line.
         *
         * @var list<array{id?: int|null, service_id?: int|null, description?: string|null, quantity: int, unit_amount_cents: int}>|null
         */
        public ?array $lines = null,
        public ?string $title = null,
    ) {}

    /**
     * Quantity × unit, summed: what a list of lines adds up to.
     *
     * @param  list<array{quantity: int|string, unit_amount_cents: int|string}>  $lines
     */
    public static function linesTotal(array $lines): int
    {
        return array_sum(array_map(fn (array $line): int => (int) $line['quantity'] * (int) $line['unit_amount_cents'], $lines));
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private static function typeFrom(ContractRequest $request, array $validated): ContractType
    {
        $existing = $request->route('contract');

        return $existing instanceof Contract
            ? $existing->type
            : ContractType::from((string) ($validated['type'] ?? ContractType::SaasRenewal->value));
    }

    public static function fromRequest(ContractRequest $request): self
    {
        $validated = $request->validated();
        $attachment = $request->file('attachment');
        $lines = isset($validated['lines']) && is_array($validated['lines'])
            ? array_values(array_map(fn (array $line): array => [
                'id' => isset($line['id']) ? (int) $line['id'] : null,
                'service_id' => isset($line['service_id']) ? (int) $line['service_id'] : null,
                'description' => isset($line['description']) ? (string) $line['description'] : null,
                'quantity' => (int) $line['quantity'],
                'unit_amount_cents' => (int) $line['unit_amount_cents'],
            ], $validated['lines']))
            : null;
        $title = isset($validated['title']) ? trim((string) $validated['title']) : null;

        return new self(
            type: self::typeFrom($request, $validated),
            clientId: isset($validated['client_id']) ? (int) $validated['client_id'] : null,
            supplierId: isset($validated['supplier_id']) ? (int) $validated['supplier_id'] : null,
            categoryId: isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            amountCents: $lines !== null ? self::linesTotal($lines) : (int) $validated['amount_cents'],
            cycle: (string) ($validated['cycle'] ?? Cycle::Once->value),
            startsOn: (string) $validated['starts_on'],
            endsOn: isset($validated['ends_on']) ? (string) $validated['ends_on'] : null,
            autoRenew: (bool) ($validated['auto_renew'] ?? false),
            notes: isset($validated['notes']) ? (string) $validated['notes'] : null,
            attachment: $attachment instanceof UploadedFile ? $attachment : null,
            milestones: array_values($validated['milestones'] ?? []),
            currentPeriod: isset($validated['current_period']) ? CurrentPeriodStatus::from((string) $validated['current_period']) : null,
            paidBeforeCents: ($validated['current_period'] ?? null) === CurrentPeriodStatus::PartlyPaid->value
                ? (int) $validated['paid_before_cents']
                : null,
            paidBeforeOn: isset($validated['paid_before_on']) ? (string) $validated['paid_before_on'] : null,
            lines: $lines,
            title: $title === '' ? null : $title,
        );
    }
}
