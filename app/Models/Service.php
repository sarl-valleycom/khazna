<?php

namespace App\Models;

use App\Data\ServiceDetails\ServiceDetails;
use App\Enums\Capability;
use App\Enums\ManagedBy;
use App\Enums\ServiceEndReason;
use App\Enums\ServiceKind;
use App\Enums\ServiceStatus;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/**
 * Something we deliver and run for a client: a domain, a mailbox plan, a website, an app.
 * How it is paid is a separate matter (contract items). A service is never deleted: it
 * ends, with a reason, and can come back.
 *
 * @property int $id
 * @property int $client_id
 * @property int $service_type_id
 * @property ServiceKind $kind
 * @property string|null $reference
 * @property string $name
 * @property string|null $hostname
 * @property string|null $identifier
 * @property ServiceStatus $status
 * @property ServiceEndReason|null $end_reason
 * @property CarbonImmutable|null $scheduled_end_on
 * @property ServiceEndReason|null $scheduled_end_reason
 * @property int|null $replaced_by_service_id
 * @property ManagedBy $managed_by
 * @property int|null $supplier_id
 * @property int|null $assigned_to
 * @property CarbonImmutable|null $ordered_on
 * @property CarbonImmutable|null $started_on
 * @property CarbonImmutable|null $activated_on
 * @property CarbonImmutable|null $suspended_on
 * @property CarbonImmutable|null $ended_on
 * @property CarbonImmutable|null $warranty_until
 * @property bool $is_legacy
 * @property array<string, mixed>|null $details
 * @property string|null $description
 * @property CarbonImmutable|null $created_at
 */
#[Fillable([
    'client_id',
    'service_type_id',
    'kind',
    'name',
    'hostname',
    'identifier',
    'status',
    'end_reason',
    'scheduled_end_on',
    'scheduled_end_reason',
    'replaced_by_service_id',
    'managed_by',
    'supplier_id',
    'assigned_to',
    'ordered_on',
    'started_on',
    'activated_on',
    'suspended_on',
    'ended_on',
    'warranty_until',
    'is_legacy',
    'details',
    'description',
])]
class Service extends Model
{
    use Auditable, SoftDeletes;

    protected function casts(): array
    {
        return [
            'client_id' => 'integer',
            'service_type_id' => 'integer',
            'kind' => ServiceKind::class,
            'status' => ServiceStatus::class,
            'end_reason' => ServiceEndReason::class,
            'scheduled_end_on' => 'immutable_date',
            'scheduled_end_reason' => ServiceEndReason::class,
            'replaced_by_service_id' => 'integer',
            'managed_by' => ManagedBy::class,
            'supplier_id' => 'integer',
            'assigned_to' => 'integer',
            'ordered_on' => 'immutable_date',
            'started_on' => 'immutable_date',
            'activated_on' => 'immutable_date',
            'suspended_on' => 'immutable_date',
            'ended_on' => 'immutable_date',
            'warranty_until' => 'immutable_date',
            'is_legacy' => 'boolean',
            'details' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        // The reference follows the id (S-0001), so it is set right after the row exists.
        static::created(function (self $service): void {
            if ($service->reference === null) {
                $service->reference = self::referenceFor($service->id);
                $service->saveQuietly();
            }
        });
    }

    public static function referenceFor(int $id): string
    {
        return sprintf('S-%04d', $id);
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<ServiceType, $this> */
    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<Service, $this> */
    public function replacedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_by_service_id');
    }

    /** @return HasMany<ServiceDeadline, $this> */
    public function deadlines(): HasMany
    {
        return $this->hasMany(ServiceDeadline::class);
    }

    /** @return HasMany<Monitor, $this> */
    public function monitors(): HasMany
    {
        return $this->hasMany(Monitor::class);
    }

    /** @return HasMany<ServiceStatusChange, $this> */
    public function statusChanges(): HasMany
    {
        return $this->hasMany(ServiceStatusChange::class)->orderBy('id');
    }

    /** @return HasMany<ContractItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ContractItem::class);
    }

    /** @return HasMany<Note, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /**
     * The client, which every service has. A soft-deleted client's services are gone with it,
     * so asking for one of them is "not found".
     */
    public function clientOrFail(): Client
    {
        return $this->client ?? throw (new ModelNotFoundException)->setModel(Client::class, [$this->client_id]);
    }

    /** The typed details of this service's kind. */
    public function typedDetails(): ServiceDetails
    {
        return $this->kind->detailsClass()::loadStored($this->details);
    }

    /**
     * Services are company-wide; a deleted client's services go with it.
     *
     * @param  Builder<Service>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->hasCapability(Capability::ServicesView)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereHas('client');
    }

    /** @param  Builder<Service>  $query */
    public function scopeLive(Builder $query): void
    {
        $query->whereIn('status', ServiceStatus::liveValues());
    }

    public function forceDelete(): ?bool
    {
        throw new LogicException(__('Services end; they are never deleted.'));
    }
}
