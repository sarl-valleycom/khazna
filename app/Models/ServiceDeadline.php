<?php

namespace App\Models;

use App\Enums\DeadlineKind;
use App\Enums\DeadlineRecurs;
use App\Enums\DeadlineSource;
use App\Enums\DeadlineStatus;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A technical expiry at a provider (architecture AD-07): a domain at its registry, a hosting
 * plan, a certificate, an Apple membership, Google Play's target API. Separate from what the
 * client pays: a client can be paid up while the domain expires next week.
 *
 * @property int $id
 * @property int $service_id
 * @property DeadlineKind $kind
 * @property string $label
 * @property CarbonImmutable $due_on
 * @property DeadlineRecurs $recurs
 * @property DeadlineSource $source
 * @property DeadlineStatus $status
 * @property CarbonImmutable|null $handled_on
 * @property int|null $handled_by
 * @property string|null $handled_note
 * @property int|null $next_deadline_id
 * @property int|null $assigned_to
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Service|null $service
 * @property-read User|null $assignee
 * @property-read User|null $handler
 */
#[Fillable(['service_id', 'kind', 'label', 'due_on', 'recurs', 'source', 'status', 'handled_on', 'handled_by', 'handled_note', 'next_deadline_id', 'assigned_to'])]
class ServiceDeadline extends Model
{
    use Auditable;

    protected function casts(): array
    {
        return [
            'service_id' => 'integer',
            'kind' => DeadlineKind::class,
            'due_on' => 'immutable_date',
            'recurs' => DeadlineRecurs::class,
            'source' => DeadlineSource::class,
            'status' => DeadlineStatus::class,
            'handled_on' => 'immutable_date',
            'handled_by' => 'integer',
            'next_deadline_id' => 'integer',
            'assigned_to' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /**
     * Still to act on: open, or missed and still to be handled late.
     *
     * @param  Builder<ServiceDeadline>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->whereIn('status', [DeadlineStatus::Open->value, DeadlineStatus::Missed->value]);
    }

    /**
     * Of a service whose client still exists and that is not ended.
     *
     * @param  Builder<ServiceDeadline>  $query
     */
    public function scopeOfLiveServices(Builder $query): void
    {
        $query->whereHas('service', fn ($service) => $service->live()->whereHas('client'));
    }

    /** Who acts on it: its own assignee, else the service's. */
    public function responsibleId(): ?int
    {
        return $this->assigned_to ?? $this->service?->assigned_to;
    }
}
