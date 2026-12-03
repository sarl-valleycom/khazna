<?php

namespace App\Models;

use App\Enums\Capability;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\Cycle;
use App\Enums\Direction;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\ContractFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/**
 * @property int $id
 * @property ContractType $type
 * @property string|null $title
 * @property Direction $direction
 * @property int|null $client_id
 * @property int|null $supplier_id
 * @property int|null $category_id
 * @property int $amount_cents
 * @property Cycle $cycle
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property ContractStatus $status
 * @property bool $auto_renew
 * @property string|null $notes
 * @property string|null $attachment_path
 * @property string|null $attachment_name
 * @property string|null $attachment_mime
 */
#[Fillable([
    'type',
    'title',
    'direction',
    'client_id',
    'supplier_id',
    'category_id',
    'amount_cents',
    'cycle',
    'starts_on',
    'ends_on',
    'status',
    'auto_renew',
    'notes',
    'attachment_path',
    'attachment_name',
    'attachment_mime',
])]
class Contract extends Model
{
    /** @use HasFactory<ContractFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'type' => ContractType::class,
            'direction' => Direction::class,
            'client_id' => 'integer',
            'supplier_id' => 'integer',
            'category_id' => 'integer',
            'amount_cents' => 'integer',
            'cycle' => Cycle::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'status' => ContractStatus::class,
            'auto_renew' => 'boolean',
        ];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<Milestone, $this> */
    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class)->orderBy('position');
    }

    /**
     * Eager-load everything a contract row shows, so a list never lazy-loads.
     *
     * @param  Builder<Contract>  $query
     */
    public function scopeWithParties(Builder $query): void
    {
        $query->with([
            'client:id,name',
            'supplier:id,name',
            'category:id,name',
        ]);
    }

    /** "Hosting + email package", or the type when the contract has no title. */
    public function displayName(): string
    {
        return $this->title !== null && $this->title !== '' ? $this->title : $this->type->label();
    }

    /** The client's or supplier's name. Needs the relations loaded. */
    public function partyName(): string
    {
        return $this->client->name ?? $this->supplier->name ?? '';
    }

    /** @return HasMany<ContractItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ContractItem::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<Due, $this> */
    public function dues(): HasMany
    {
        return $this->hasMany(Due::class);
    }

    /**
     * Contracts are company-wide. Without billing access nothing is visible; without cost
     * access (account managers) only live clients' contracts are, never costs.
     *
     * @param  Builder<Contract>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->hasCapability(Capability::BillingView)) {
            $query->whereRaw('1 = 0');

            return;
        }

        // whereHas also leaves out contracts of deleted clients, as before.
        if (! $user->hasCapability(Capability::CostsManage)) {
            $query->whereHas('client');
        }
    }

    /**
     * Whether this belongs to a client that still exists: a soft-deleted client's records
     * are hidden from account managers. Uses the loaded relation when there is one, so a
     * list never lazy-loads it.
     */
    public function hasLiveClient(): bool
    {
        if ($this->client_id === null) {
            return false;
        }

        return $this->relationLoaded('client')
            ? $this->client !== null
            : $this->client()->exists();
    }

    public function forceDelete(): ?bool
    {
        throw new LogicException(__('Contracts are soft-deleted and cannot be permanently deleted.'));
    }
}
