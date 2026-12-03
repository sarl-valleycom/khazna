<?php

namespace App\Data;

use App\Enums\ServiceKind;
use App\Models\ServiceType;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A catalog entry as the service form offers it, with the defaults it prefills. */
#[TypeScript]
class ServiceTypeOptionData extends Data
{
    public function __construct(
        public int $id,
        public ServiceKind $kind,
        public string $name,
        public ?string $defaultCycle,
        public ?int $defaultUnitAmountCents,
        public ?string $unitLabel,
        public ?int $defaultSupplierId,
        public ?int $warrantyMonths,
        public bool $active,
    ) {}

    /** Without $withPrice (no billing access) the default price is left out. */
    public static function fromType(ServiceType $type, bool $withPrice = true): self
    {
        return new self(
            id: $type->id,
            kind: $type->kind,
            name: $type->name,
            defaultCycle: $type->default_cycle?->value,
            defaultUnitAmountCents: $withPrice ? $type->default_unit_amount_cents : null,
            unitLabel: $type->unit_label,
            defaultSupplierId: $type->default_supplier_id,
            warrantyMonths: $type->warranty_months,
            active: $type->active,
        );
    }
}
