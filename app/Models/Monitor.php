<?php

namespace App\Models;

use App\Enums\MonitorKind;
use App\Enums\MonitorStatus;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An automatic check on a service (MON-01): a website answering, a certificate, MX or A
 * records, a registry expiry, an App Store listing. Only status changes reach the timeline.
 *
 * @property int $id
 * @property int $service_id
 * @property MonitorKind $kind
 * @property string $target
 * @property array<int|string, mixed>|null $expected
 * @property int $interval_minutes
 * @property bool $enabled
 * @property MonitorStatus $status
 * @property int $consecutive_failures
 * @property CarbonImmutable|null $last_checked_at
 * @property CarbonImmutable|null $next_check_at
 * @property CarbonImmutable|null $last_changed_at
 * @property array<string, mixed>|null $last_value
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Service|null $service
 */
#[Fillable(['service_id', 'kind', 'target', 'expected', 'interval_minutes', 'enabled', 'status', 'consecutive_failures', 'last_checked_at', 'next_check_at', 'last_changed_at', 'last_value'])]
class Monitor extends Model
{
    use Auditable;

    protected function casts(): array
    {
        return [
            'service_id' => 'integer',
            'kind' => MonitorKind::class,
            'expected' => 'array',
            'interval_minutes' => 'integer',
            'enabled' => 'boolean',
            'status' => MonitorStatus::class,
            'consecutive_failures' => 'integer',
            'last_checked_at' => 'immutable_datetime',
            'next_check_at' => 'immutable_datetime',
            'last_changed_at' => 'immutable_datetime',
            'last_value' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return HasMany<MonitorResult, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(MonitorResult::class);
    }

    /**
     * Enabled, on a service that runs (not ended) for a client that still exists.
     *
     * @param  Builder<Monitor>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('enabled', true)->onLiveServices();
    }

    /**
     * On a service that runs (not ended) for a client that still exists, enabled or not.
     *
     * @param  Builder<Monitor>  $query
     */
    public function scopeOnLiveServices(Builder $query): void
    {
        $query->whereHas('service', fn ($service) => $service->live()->whereHas('client'));
    }

    /** The host it talks to, so two checks never hit the same host at once. */
    public function host(): string
    {
        $host = parse_url(str_contains($this->target, '://') ? $this->target : 'https://'.$this->target, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? mb_strtolower($host) : mb_strtolower($this->target);
    }

    /**
     * A check's result is not an edit: only what a person sets (target, expected value,
     * interval, on or off) is audited.
     *
     * @return list<string>
     */
    protected function auditExcludedAttributes(): array
    {
        return ['status', 'consecutive_failures', 'last_checked_at', 'next_check_at', 'last_changed_at', 'last_value'];
    }
}
