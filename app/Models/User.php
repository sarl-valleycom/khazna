<?php

namespace App\Models;

use App\Enums\Capability;
use App\Enums\Role;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasVisibility;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $login_code_hash
 * @property Carbon|null $login_code_set_at
 * @property Role $role
 * @property bool $active
 * @property int|null $office_id
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property array<string, array{in_app?: bool, digest?: bool}>|null $notification_preferences Per notification type (07).
 * @property Carbon|null $digest_sent_at
 */
#[Fillable(['name', 'email', 'password', 'role', 'active', 'office_id'])]
#[Hidden(['password', 'login_code_hash', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, HasVisibility, Notifiable, TwoFactorAuthenticatable {
        Auditable::auditSecurityAttributes as private baseAuditSecurityAttributes;
        Auditable::auditExcludedAttributes as private baseAuditExcludedAttributes;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'login_code_set_at' => 'datetime',
            'role' => Role::class,
            'active' => 'boolean',
            'office_id' => 'integer',
            'two_factor_confirmed_at' => 'datetime',
            'notification_preferences' => 'array',
            'digest_sent_at' => 'datetime',
        ];
    }

    /**
     * Setting, changing or switching off the login code leaves an audit row
     * (who and when) without ever logging the hash.
     *
     * @return list<string>
     */
    protected function auditSecurityAttributes(): array
    {
        return [...$this->baseAuditSecurityAttributes(), 'login_code_hash'];
    }

    /** @return list<string> */
    protected function auditExcludedAttributes(): array
    {
        return [...$this->baseAuditExcludedAttributes(), 'login_code_hash'];
    }

    public function hasLoginCode(): bool
    {
        return $this->login_code_hash !== null;
    }

    /** @return BelongsTo<Office, $this> */
    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    /** What this user may do. Policies, gates and the sidebar ask this, not the role. */
    public function hasCapability(Capability $capability): bool
    {
        return $this->role->has($capability);
    }

    public function isOwner(): bool
    {
        return $this->role === Role::Owner;
    }

    public function isFinance(): bool
    {
        return $this->role === Role::Finance;
    }

    public function isAccountManager(): bool
    {
        return $this->role === Role::AccountManager;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function isRestrictedToOffice(): bool
    {
        return $this->office_id !== null;
    }

    /**
     * Finance reads attendance like HR does (sessions, presence, monthly
     * summary, holidays, leave, settings) but cannot change any of it.
     */
    public function canViewAttendance(): bool
    {
        return $this->hasCapability(Capability::AttendanceView);
    }

    public function canViewSalaries(): bool
    {
        return $this->isOwner()
            || ($this->isFinance() && (bool) config('khazna.finance_can_view_salaries'));
    }
}
