<?php

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The Credentials tab of a client or service page. Someone without vault access gets the
 * count and nothing else ("3 credentials (no access)"); nobody gets a secret (VLT-11).
 */
#[TypeScript]
class VaultPanelData extends Data
{
    /**
     * @param  list<CredentialData>|null  $credentials  Null without vault access.
     * @param  list<array{id: int, name: string}>  $services  The client's services, to attach a credential to.
     * @param  list<array{value: string, label: string, multiline: bool}>  $kinds
     * @param  list<array{value: string, label: string}>  $owners
     * @param  list<array{value: string, label: string}>  $sensitivities
     */
    public function __construct(
        public bool $configured,
        public bool $canUse,
        public int $count,
        public ?array $credentials,
        public array $services,
        public array $kinds,
        public array $owners,
        public array $sensitivities,
        public int $showSeconds,
        public int $suggestedRotationDays,
    ) {}
}
