<?php

namespace App\Models;

use App\Enums\MonitorStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One check. Kept 90 days (monitors:prune); status changes live on in the timeline.
 *
 * @property int $id
 * @property int $monitor_id
 * @property CarbonImmutable $checked_at
 * @property MonitorStatus $status
 * @property int|null $latency_ms
 * @property array<string, mixed>|null $value
 */
#[Fillable(['monitor_id', 'checked_at', 'status', 'latency_ms', 'value'])]
class MonitorResult extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'monitor_id' => 'integer',
            'checked_at' => 'immutable_datetime',
            'status' => MonitorStatus::class,
            'latency_ms' => 'integer',
            'value' => 'array',
        ];
    }

    /** @return BelongsTo<Monitor, $this> */
    public function monitor(): BelongsTo
    {
        return $this->belongsTo(Monitor::class);
    }
}
