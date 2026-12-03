<?php

namespace App\Models;

use App\Enums\ServiceEndReason;
use App\Enums\ServiceStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One move of a service from a status to another: the queryable history behind churn and
 * duration reports. Rows are written by ChangeServiceStatus and never edited.
 *
 * @property int $id
 * @property int $service_id
 * @property ServiceStatus|null $from_status
 * @property ServiceStatus $to_status
 * @property ServiceEndReason|null $end_reason
 * @property string|null $reason
 * @property CarbonImmutable $effective_on
 * @property int|null $changed_by
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['service_id', 'from_status', 'to_status', 'end_reason', 'reason', 'effective_on', 'changed_by'])]
class ServiceStatusChange extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'service_id' => 'integer',
            'from_status' => ServiceStatus::class,
            'to_status' => ServiceStatus::class,
            'end_reason' => ServiceEndReason::class,
            'effective_on' => 'immutable_date',
            'changed_by' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A status change is history: it is never edited.'));
        static::deleting(fn () => throw new LogicException('A status change is history: it is never deleted.'));
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<User, $this> */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
