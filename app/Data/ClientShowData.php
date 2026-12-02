<?php

namespace App\Data;

use App\Enums\ClientKind;
use App\Enums\ClientLifecycle;
use App\Enums\ClientSource;
use App\Enums\DatePrecision;
use App\Enums\Language;
use App\Models\Client;
use App\Models\Due;
use App\Models\Tag;
use App\Models\User;
use App\Support\Dates;
use App\Support\Phone;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class ClientShowData extends Data
{
    /**
     * @param  array{nif: string|null, nis: string|null, rc: string|null, ai: string|null, rib: string|null}|null  $legal  Only for users with clients.legal.
     * @param  list<TagData>  $tags
     * @param  array{update: bool, delete: bool, annotate: bool, viewLegal: bool, viewBilling: bool, recordHistory: bool, moderateTimeline: bool}  $abilities
     */
    public function __construct(
        public int $id,
        public ?string $code,
        public string $name,
        public ?string $legalName,
        public ClientKind $kind,
        public string $kindLabel,
        public ClientLifecycle $lifecycle,
        public string $lifecycleLabel,
        public ?string $clientSince,
        public ?DatePrecision $clientSincePrecision,
        public ?string $clientSinceLabel,
        public ?ClientSource $source,
        public ?string $sourceLabel,
        public ?ClientOptionData $referredBy,
        public ?ClientOptionData $parent,
        public ?string $industry,
        public ?string $contact,
        public ?string $phone,
        public ?string $phoneDisplay,
        public ?string $email,
        public ?string $address,
        public ?string $wilaya,
        public ?string $city,
        public ?string $website,
        public Language $preferredLanguage,
        public ?array $legal,
        public ?string $notes,
        public array $tags,
        public string $createdAt,
        public array $abilities,
    ) {}

    public static function fromClient(Client $client, User $viewer): self
    {
        $client->loadMissing(['tags', 'referredBy:id,name,code', 'parent:id,name,code']);
        $viewLegal = $viewer->can('viewLegal', Client::class);

        return new self(
            id: $client->id,
            code: $client->code,
            name: $client->name,
            legalName: $client->legal_name,
            kind: $client->kind,
            kindLabel: $client->kind->label(),
            lifecycle: $client->lifecycle,
            lifecycleLabel: $client->lifecycle->label(),
            clientSince: $client->client_since?->toDateString(),
            clientSincePrecision: $client->client_since_precision,
            clientSinceLabel: $client->client_since === null ? null : Dates::withPrecision($client->client_since, $client->client_since_precision ?? DatePrecision::Day),
            source: $client->source,
            sourceLabel: $client->source?->label(),
            referredBy: $client->referredBy === null ? null : ClientOptionData::fromClient($client->referredBy),
            parent: $client->parent === null ? null : ClientOptionData::fromClient($client->parent),
            industry: $client->industry,
            contact: $client->contact,
            phone: $client->phone,
            phoneDisplay: Phone::formatLocal($client->phone) ?? $client->phone,
            email: $client->email,
            address: $client->address,
            wilaya: $client->wilaya,
            city: $client->city,
            website: $client->website,
            preferredLanguage: $client->preferred_language,
            legal: $viewLegal ? [
                'nif' => $client->nif,
                'nis' => $client->nis,
                'rc' => $client->rc,
                'ai' => $client->ai,
                'rib' => $client->rib,
            ] : null,
            notes: $client->notes,
            tags: array_values($client->tags->map(fn (Tag $tag): TagData => TagData::fromTag($tag))->all()),
            createdAt: $client->created_at?->toIso8601String() ?? '',
            abilities: [
                'update' => $viewer->can('update', $client),
                'delete' => $viewer->can('delete', $client),
                'annotate' => $viewer->can('annotate', $client),
                'viewLegal' => $viewLegal,
                'viewBilling' => $viewer->can('view-billing'),
                'recordHistory' => $viewer->can('recordHistory', Due::class),
                'moderateTimeline' => $viewer->can('moderateTimeline', Client::class),
            ],
        );
    }
}
