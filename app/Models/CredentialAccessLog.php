<?php

namespace App\Models;

use App\Enums\CredentialAction;
use App\Enums\RevealDenial;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Who did what with a credential, and when (VLT-10): every reveal, every refused attempt,
 * and every change. Append-only: a row is never edited or deleted.
 *
 * @property int $id
 * @property int $credential_id
 * @property int $user_id
 * @property CredentialAction $action
 * @property string|null $reason
 * @property RevealDenial|null $denial
 * @property string|null $ip
 * @property string|null $user_agent
 * @property CarbonImmutable $created_at
 */
#[Fillable(['credential_id', 'user_id', 'action', 'reason', 'denial', 'ip', 'user_agent', 'created_at'])]
class CredentialAccessLog extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'credential_id' => 'integer',
            'user_id' => 'integer',
            'action' => CredentialAction::class,
            'denial' => RevealDenial::class,
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('A vault access-log row is never edited.');
        });

        static::deleting(function (): void {
            throw new LogicException('A vault access-log row is never deleted.');
        });
    }

    /** @return BelongsTo<Credential, $this> */
    public function credential(): BelongsTo
    {
        return $this->belongsTo(Credential::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
