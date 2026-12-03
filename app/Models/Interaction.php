<?php

namespace App\Models;

use App\Enums\InteractionChannel;
use App\Enums\InteractionDirection;
use App\Enums\InteractionOutcome;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A call, message, meeting or visit with a client, and what to do next.
 *
 * @property int $id
 * @property int $client_id
 * @property int|null $contact_id
 * @property int|null $service_id
 * @property int|null $user_id
 * @property InteractionChannel $channel
 * @property InteractionDirection $direction
 * @property CarbonImmutable $occurred_at
 * @property string $summary
 * @property string|null $details
 * @property InteractionOutcome|null $outcome
 * @property CarbonImmutable|null $follow_up_on
 * @property int|null $follow_up_user_id
 * @property CarbonImmutable|null $follow_up_done_at
 */
#[Fillable([
    'client_id', 'contact_id', 'service_id', 'user_id', 'channel', 'direction', 'occurred_at',
    'summary', 'details', 'outcome', 'follow_up_on', 'follow_up_user_id', 'follow_up_done_at',
])]
class Interaction extends Model
{
    use Auditable, SoftDeletes;

    protected function casts(): array
    {
        return [
            'client_id' => 'integer',
            'contact_id' => 'integer',
            'service_id' => 'integer',
            'user_id' => 'integer',
            'channel' => InteractionChannel::class,
            'direction' => InteractionDirection::class,
            'occurred_at' => 'immutable_datetime',
            'outcome' => InteractionOutcome::class,
            'follow_up_on' => 'immutable_date',
            'follow_up_user_id' => 'integer',
            'follow_up_done_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function followUpUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'follow_up_user_id');
    }

    /**
     * Follow-ups still to do.
     *
     * @param  Builder<Interaction>  $query
     */
    public function scopeOpenFollowUps(Builder $query): void
    {
        $query->whereNotNull($query->qualifyColumn('follow_up_on'))
            ->whereNull($query->qualifyColumn('follow_up_done_at'));
    }
}
