<?php

namespace App\Data;

use App\Enums\ClientLifecycle;
use App\Models\Client;
use App\Models\Tag;
use App\Models\User;
use App\Support\Money;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One row of the client list. Money columns are null for viewers without billing access,
 * so they never reach the page.
 */
#[TypeScript]
class ClientRowData extends Data
{
    /**
     * @param  list<TagData>  $tags
     * @param  array{view: bool, update: bool, delete: bool}  $abilities
     */
    public function __construct(
        public int $id,
        public ?string $code,
        public string $name,
        public ?string $legalName,
        public ClientLifecycle $lifecycle,
        public string $lifecycleLabel,
        public ?string $contact,
        public ?string $phone,
        public ?string $phoneDisplay,
        public ?string $email,
        public ?string $address,
        public ?string $notes,
        public ?string $wilaya,
        public array $tags,
        public ?int $openBalanceCents,
        public ?string $openBalanceFormatted,
        public ?string $nextDueOn,
        public ?string $lastInteractionAt,
        public array $abilities,
    ) {}

    /** Reads `open_balance_cents`, `next_due_on` and `last_interaction_at` when ClientIndexQuery selected them. */
    public static function fromClient(Client $client, User $viewer): self
    {
        $billing = $viewer->can('view-billing');
        $balance = $billing && $client->getAttribute('open_balance_cents') !== null ? (int) $client->getAttribute('open_balance_cents') : null;

        return new self(
            id: $client->id,
            code: $client->code,
            name: $client->name,
            legalName: $client->legal_name,
            lifecycle: $client->lifecycle,
            lifecycleLabel: $client->lifecycle->label(),
            contact: $client->contact,
            phone: $client->phone,
            phoneDisplay: Phone::formatLocal($client->phone) ?? $client->phone,
            email: $client->email,
            address: $client->address,
            notes: $client->notes,
            wilaya: $client->wilaya,
            tags: $client->relationLoaded('tags')
                ? array_values($client->tags->map(fn (Tag $tag): TagData => TagData::fromTag($tag))->all())
                : [],
            openBalanceCents: $balance,
            openBalanceFormatted: $balance === null ? null : Money::fromCents($balance)->format(),
            nextDueOn: $billing ? self::date($client->getAttribute('next_due_on')) : null,
            lastInteractionAt: self::date($client->getAttribute('last_interaction_at'), true),
            abilities: [
                'view' => $viewer->can('view', $client),
                'update' => $viewer->can('update', $client),
                'delete' => $viewer->can('delete', $client),
            ],
        );
    }

    private static function date(mixed $value, bool $withTime = false): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $string = (string) $value;

        // A raw "Y-m-d H:i:s" is UTC without saying so: the browser would read it as local time
        // (or not at all). Send it as ISO 8601 with its offset.
        return $withTime ? CarbonImmutable::parse($string, 'UTC')->toIso8601String() : substr($string, 0, 10);
    }
}
