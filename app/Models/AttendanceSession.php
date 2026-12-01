<?php

namespace App\Models;

use App\Enums\AttendanceReviewStatus;
use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\AttendanceSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property int $employee_id
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 * @property AttendanceStatus $status
 * @property AttendanceReviewStatus $review_status
 * @property string|null $report
 * @property string|null $blockers
 * @property AttendanceSource $source
 * @property int|null $closed_by
 * @property Collection<int, AttendanceBreak> $breaks
 */
#[Fillable([
    'employee_id', 'started_at', 'ended_at', 'status', 'review_status',
    'report', 'blockers', 'source', 'closed_by',
])]
class AttendanceSession extends Model
{
    /** A session longer than this goes to the review queue and cannot be self-corrected. */
    public const LONG_SESSION_SECONDS = 12 * 3600;

    /** @use HasFactory<AttendanceSessionFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'employee_id' => 'integer',
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'status' => AttendanceStatus::class,
            'review_status' => AttendanceReviewStatus::class,
            'source' => AttendanceSource::class,
            'closed_by' => 'integer',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** @return HasMany<AttendanceBreak, $this> */
    public function breaks(): HasMany
    {
        return $this->hasMany(AttendanceBreak::class, 'session_id');
    }

    /** @return HasMany<CorrectionRequest, $this> */
    public function correctionRequests(): HasMany
    {
        return $this->hasMany(CorrectionRequest::class, 'session_id');
    }

    /** @param Builder<static> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('ended_at');
    }

    /**
     * Sessions that share a moment with [start, end). An open session runs on,
     * so it overlaps anything after its start.
     *
     * @param  Builder<static>  $query
     */
    public function scopeOverlapping(Builder $query, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $query->where('started_at', '<', $end->utc())
            ->where(fn (Builder $inner) => $inner->whereNull('ended_at')->orWhere('ended_at', '>', $start->utc()));
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null;
    }
}
