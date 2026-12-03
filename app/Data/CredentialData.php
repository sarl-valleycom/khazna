<?php

namespace App\Data;

use App\Enums\CredentialKind;
use App\Enums\CredentialOwner;
use App\Enums\CredentialSensitivity;
use App\Models\Credential;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A credential in a list (VLT-05): what it is, where, whose, how sensitive, when its secret
 * last changed. There is no secret property here, by design (VLT-07): a secret travels only
 * in the reveal endpoint's JSON answer.
 */
#[TypeScript]
class CredentialData extends Data
{
    public function __construct(
        public int $id,
        public string $label,
        public CredentialKind $kind,
        public string $kindLabel,
        public bool $multiline,
        public ?string $url,
        public ?string $username,
        public CredentialOwner $owner,
        public string $ownerLabel,
        public CredentialSensitivity $sensitivity,
        public ?int $serviceId,
        public ?string $serviceName,
        public ?int $rotateEveryDays,
        /** When the secret last changed, or when it was stored. ISO 8601. */
        public ?string $rotatedAt,
        public ?string $rotationDueOn,
        public bool $rotationDue,
        public ?string $expiresOn,
        public bool $expired,
        public ?string $createdBy,
    ) {}

    public static function fromCredential(Credential $credential, CarbonImmutable $today): self
    {
        $due = $credential->rotationDueOn();
        $service = $credential->relationLoaded('service') ? $credential->service : null;
        $creator = $credential->relationLoaded('creator') ? $credential->creator : null;

        return new self(
            id: $credential->id,
            label: $credential->label,
            kind: $credential->kind,
            kindLabel: $credential->kind->label(),
            multiline: $credential->kind->multiline(),
            url: $credential->url,
            username: $credential->username,
            owner: $credential->owner,
            ownerLabel: $credential->owner->label(),
            sensitivity: $credential->sensitivity,
            serviceId: $credential->service_id,
            serviceName: $service?->name,
            rotateEveryDays: $credential->rotate_every_days,
            rotatedAt: ($credential->rotated_at ?? $credential->created_at)?->toIso8601String(),
            rotationDueOn: $due?->toDateString(),
            rotationDue: $due !== null && $due->toDateString() <= $today->toDateString(),
            expiresOn: $credential->expires_on?->toDateString(),
            expired: $credential->expires_on !== null && $credential->expires_on->toDateString() < $today->toDateString(),
            createdBy: $creator?->name,
        );
    }
}
