<?php

namespace App\Data;

use App\Enums\ServiceKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A kind with what its form needs: whether it has a domain, what its identifier is, its details fields. */
#[TypeScript]
class ServiceKindData extends Data
{
    /**
     * @param  list<array{key: string, label: string, type: string, options?: list<array{value: string, label: string}>, hint?: string}>  $fields
     */
    public function __construct(
        public ServiceKind $value,
        public string $label,
        public bool $usesHostname,
        public ?string $identifierLabel,
        public bool $isApp,
        public array $fields,
    ) {}

    public static function fromKind(ServiceKind $kind): self
    {
        return new self(
            value: $kind,
            label: $kind->label(),
            usesHostname: $kind->usesHostname(),
            identifierLabel: $kind->identifierLabel(),
            isApp: $kind->isApp(),
            fields: $kind->detailsClass()::fields(),
        );
    }

    /** @return list<self> */
    public static function forAll(): array
    {
        return array_map(self::fromKind(...), ServiceKind::cases());
    }
}
