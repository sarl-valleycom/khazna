<?php

namespace App\Models;

use App\Enums\ClientKind;
use App\Enums\ClientLifecycle;
use App\Enums\ClientSource;
use App\Enums\DatePrecision;
use App\Enums\Language;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/**
 * A client is shared by every office and every user, like its contracts and
 * dues. Only money accounts belong to an office.
 *
 * @property int $id
 * @property string|null $code
 * @property ClientKind $kind
 * @property string $name
 * @property string|null $legal_name
 * @property ClientLifecycle $lifecycle
 * @property CarbonImmutable|null $client_since
 * @property DatePrecision|null $client_since_precision
 * @property ClientSource|null $source
 * @property int|null $referred_by_client_id
 * @property int|null $parent_id
 * @property string|null $industry
 * @property string|null $contact
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address
 * @property string|null $wilaya
 * @property string|null $city
 * @property string|null $website
 * @property Language $preferred_language
 * @property string|null $nif
 * @property string|null $nis
 * @property string|null $rc
 * @property string|null $ai
 * @property string|null $rib
 * @property string|null $notes
 * @property string|null $crm_lead_id
 * @property CarbonImmutable|null $created_at
 */
#[Fillable([
    'kind',
    'name',
    'legal_name',
    'lifecycle',
    'client_since',
    'client_since_precision',
    'source',
    'referred_by_client_id',
    'parent_id',
    'industry',
    'contact',
    'phone',
    'email',
    'address',
    'wilaya',
    'city',
    'website',
    'preferred_language',
    'nif',
    'nis',
    'rc',
    'ai',
    'rib',
    'notes',
    'crm_lead_id',
])]
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use Auditable, HasFactory, SoftDeletes;

    /** Legal identifiers: only users with clients.legal see or change them. */
    public const LEGAL_FIELDS = ['nif', 'nis', 'rc', 'ai', 'rib'];

    protected function casts(): array
    {
        return [
            'kind' => ClientKind::class,
            'lifecycle' => ClientLifecycle::class,
            'client_since' => 'immutable_date',
            'client_since_precision' => DatePrecision::class,
            'source' => ClientSource::class,
            'referred_by_client_id' => 'integer',
            'parent_id' => 'integer',
            'preferred_language' => Language::class,
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        // The code follows the id (C-0001), so it is set right after the row exists.
        static::created(function (self $client): void {
            if ($client->code === null) {
                $client->code = sprintf('C-%04d', $client->id);
                $client->saveQuietly();
            }
        });
    }

    /** @return HasMany<Contract, $this> */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    /** @return HasMany<Service, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /** @return HasMany<Due, $this> */
    public function dues(): HasMany
    {
        return $this->hasMany(Due::class);
    }

    /** @return HasMany<Contact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /** @return HasMany<ClientEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ClientEvent::class);
    }

    /** @return HasMany<Note, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    /** @return HasMany<Interaction, $this> */
    public function interactions(): HasMany
    {
        return $this->hasMany(Interaction::class);
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /** @return MorphToMany<Tag, $this> */
    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }

    /** @return BelongsTo<Client, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return BelongsTo<Client, $this> */
    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'referred_by_client_id');
    }

    /** "Name (C-0001)", for places where the name alone could be ambiguous. */
    public function label(): string
    {
        return $this->code === null ? $this->name : "{$this->name} ({$this->code})";
    }

    public function forceDelete(): ?bool
    {
        throw new LogicException(__('Clients are soft-deleted and cannot be permanently deleted.'));
    }
}
