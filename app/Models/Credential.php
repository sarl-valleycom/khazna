<?php

namespace App\Models;

use App\Enums\CredentialKind;
use App\Enums\CredentialOwner;
use App\Enums\CredentialSensitivity;
use App\Models\Concerns\Auditable;
use App\Support\AlgerianDate;
use Carbon\CarbonImmutable;
use Database\Factories\CredentialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/**
 * An access we hold for a client: a control panel, an admin panel, an SFTP account, an API
 * key, a transfer code, or a pointer to an account kept in the password manager (08.6).
 *
 * The secret exists here only as ciphertext made by VaultCipher. It is not fillable, never
 * serialized, never audited, and no Data class has a property for it (VLT-07). Removing a
 * credential soft-deletes it; its access history stays.
 *
 * @property int $id
 * @property int $client_id
 * @property int|null $service_id
 * @property string $label
 * @property CredentialKind $kind
 * @property string|null $url
 * @property string|null $username
 * @property string|null $secret_ciphertext
 * @property int|null $key_version
 * @property CredentialOwner $owner
 * @property CredentialSensitivity $sensitivity
 * @property int|null $rotate_every_days
 * @property CarbonImmutable|null $rotated_at
 * @property CarbonImmutable|null $expires_on
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
#[Fillable([
    'client_id', 'service_id', 'label', 'kind', 'url', 'username', 'owner', 'sensitivity',
    'rotate_every_days', 'rotated_at', 'expires_on', 'created_by', 'updated_by',
])]
#[Hidden(['secret_ciphertext'])]
class Credential extends Model
{
    /** @use HasFactory<CredentialFactory> */
    use Auditable, HasFactory, SoftDeletes {
        Auditable::auditExcludedAttributes as private baseAuditExcludedAttributes;
    }

    protected function casts(): array
    {
        return [
            'client_id' => 'integer',
            'service_id' => 'integer',
            'kind' => CredentialKind::class,
            'key_version' => 'integer',
            'owner' => CredentialOwner::class,
            'sensitivity' => CredentialSensitivity::class,
            'rotate_every_days' => 'integer',
            'rotated_at' => 'immutable_datetime',
            'expires_on' => 'immutable_date',
            'created_by' => 'integer',
            'updated_by' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    /** @return list<string> */
    protected function auditExcludedAttributes(): array
    {
        return [...$this->baseAuditExcludedAttributes(), 'secret_ciphertext', 'key_version'];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<CredentialAccessLog, $this> */
    public function accessLogs(): HasMany
    {
        return $this->hasMany(CredentialAccessLog::class);
    }

    /**
     * Credentials whose rotation is due on or before this date (VLT-13).
     *
     * @param  Builder<Credential>  $query
     */
    public function scopeRotationDue(Builder $query, CarbonImmutable $on): void
    {
        // Counted from the last change of secret, or from when it was stored. Rotation
        // days are whole Algiers days: compare the stored instant with that day's end.
        $query->whereNotNull('rotate_every_days')
            ->whereRaw(
                self::rotationDueAt($query).' <= ?',
                [AlgerianDate::endOfDayUtc($on->toDateString())->toDateTimeString()],
            );
    }

    /**
     * The most overdue first.
     *
     * @param  Builder<Credential>  $query
     */
    public function scopeOrderByRotationDue(Builder $query): void
    {
        $query->orderByRaw(self::rotationDueAt($query))->orderBy('id');
    }

    /**
     * When the secret is due to change, in SQL: MySQL in production, SQLite on a developer's machine.
     *
     * @param  Builder<Credential>  $query
     * @return literal-string
     */
    private static function rotationDueAt(Builder $query): string
    {
        return $query->getModel()->getConnection()->getDriverName() === 'sqlite'
            ? "datetime(COALESCE(rotated_at, created_at), '+' || rotate_every_days || ' days')"
            : 'DATE_ADD(COALESCE(rotated_at, created_at), INTERVAL rotate_every_days DAY)';
    }

    /** The day the secret should next be changed, if it has a rotation period. */
    public function rotationDueOn(): ?CarbonImmutable
    {
        if ($this->rotate_every_days === null) {
            return null;
        }

        $from = $this->rotated_at ?? $this->created_at;

        return $from === null ? null : AlgerianDate::toAlgiers($from)->addDays($this->rotate_every_days)->startOfDay();
    }

    public function forceDelete(): ?bool
    {
        throw new LogicException('Credentials are soft-deleted: their access history stays.');
    }
}
