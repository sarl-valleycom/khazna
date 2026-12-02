<?php

namespace App\Models;

use App\Enums\ActorType;
use App\Enums\ClientEventType;
use App\Enums\DatePrecision;
use App\Enums\EventAudience;
use App\Enums\EventCategory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * One thing that happened in a client relationship. Written only by TimelineWriter, never
 * edited: the owner may pin it or redact a payload entered by mistake, nothing else.
 *
 * @property int $id
 * @property int $client_id
 * @property int|null $service_id
 * @property ClientEventType $type
 * @property EventCategory $category
 * @property EventAudience $audience
 * @property int $importance
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property CarbonImmutable $occurred_at
 * @property DatePrecision $occurred_precision
 * @property ActorType $actor_type
 * @property int|null $actor_id
 * @property string $summary
 * @property array<string, mixed>|null $payload
 * @property bool $pinned
 * @property string|null $dedupe_key
 * @property string|null $batch_uuid
 * @property CarbonImmutable|null $redacted_at
 * @property int|null $redacted_by
 * @property CarbonImmutable|null $created_at
 */
#[Fillable([
    'client_id', 'service_id', 'type', 'category', 'audience', 'importance', 'subject_type',
    'subject_id', 'occurred_at', 'occurred_precision', 'actor_type', 'actor_id', 'summary',
    'payload', 'pinned', 'dedupe_key', 'batch_uuid', 'redacted_at', 'redacted_by',
])]
class ClientEvent extends Model
{
    public const UPDATED_AT = null;

    /** The only columns that may change after an event is written. */
    private const MUTABLE = ['pinned', 'payload', 'summary', 'redacted_at', 'redacted_by'];

    protected function casts(): array
    {
        return [
            'client_id' => 'integer',
            'service_id' => 'integer',
            'type' => ClientEventType::class,
            'category' => EventCategory::class,
            'audience' => EventAudience::class,
            'importance' => 'integer',
            'subject_id' => 'integer',
            'occurred_at' => 'immutable_datetime',
            'occurred_precision' => DatePrecision::class,
            'actor_type' => ActorType::class,
            'actor_id' => 'integer',
            'payload' => 'array',
            'pinned' => 'boolean',
            'redacted_at' => 'immutable_datetime',
            'redacted_by' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $event): void {
            $changed = array_diff(array_keys($event->getDirty()), self::MUTABLE);

            if ($changed !== []) {
                throw new LogicException('A timeline event is never edited (tried: '.implode(', ', $changed).').');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('A timeline event is never deleted.');
        });
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Only the events this user may see, decided in SQL.
     *
     * @param  Builder<ClientEvent>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn($query->qualifyColumn('audience'), EventAudience::visibleValues($user));
    }

    public function isRedacted(): bool
    {
        return $this->redacted_at !== null;
    }
}
