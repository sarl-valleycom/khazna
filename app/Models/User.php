<?php

namespace App\Models;

use App\Actions\Credentials\ReportVaultOffboarding;
use App\Enums\Capability;
use App\Enums\Role;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasVisibility;
use App\Support\Vault\OffboardingReport;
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
 * @property bool $vault_access vault.use for someone other than the owner (08).
 * @property int|null $office_id
 * @property int|null $own_account_id The one money account this user may see; null means every account of their office(s).
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property array<string, array{in_app?: bool, digest?: bool}>|null $notification_preferences Per notification type (07).
 * @property Carbon|null $digest_sent_at
 */
#[Fillable(['name', 'email', 'password', 'role', 'active', 'vault_access', 'office_id', 'own_account_id'])]
#[Hidden(['password', 'login_code_hash', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, HasVisibility, Notifiable, TwoFactorAuthenticatable {
        Auditable::auditSecurityAttributes as private baseAuditSecurityAttributes;
        Auditable::auditExcludedAttributes as private baseAuditExcludedAttributes;
    }

    /**
     * The column's default, also on a user built in memory, so saving one never reads as
     * vault access going from nothing to "no" in the audit log. own_account_id is
     * read on every money page, so it must exist on a user that was never reloaded.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'vault_access' => false,
        'own_account_id' => null,
    ];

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
            'vault_access' => 'boolean',
            'office_id' => 'integer',
            'own_account_id' => 'integer',
            'two_factor_confirmed_at' => 'datetime',
            'notification_preferences' => 'array',
            'digest_sent_at' => 'datetime',
        ];
    }

    /**
     * Losing vault access, by deactivation, by losing the flag or by leaving the owner role,
     * sends the vault auditors the list of secrets this person saw (VLT-14).
     */
    protected static function booted(): void
    {
        static::updated(function (self $user): void {
            if (! $user->wasChanged(['active', 'vault_access', 'role'])) {
                return;
            }

            $attributes = $user->getAttributes();
            $had = OffboardingReport::hadAccess((bool) $user->getOriginal('active'), $user->getOriginal('role'), (bool) $user->getOriginal('vault_access'));
            $has = OffboardingReport::hadAccess((bool) ($attributes['active'] ?? false), $attributes['role'] ?? null, (bool) ($attributes['vault_access'] ?? false));

            if ($had && ! $has) {
                app(ReportVaultOffboarding::class)->handle($user);
            }
        });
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

    /** @return BelongsTo<Account, $this> */
    public function ownAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'own_account_id');
    }

    /**
     * What this user may do. Policies, gates and the sidebar ask this, not the role. Vault
     * access is the one capability given per person (08.3): the owner has it by role, a
     * named technician through their vault_access flag.
     */
    public function hasCapability(Capability $capability): bool
    {
        if ($capability === Capability::VaultUse && $this->hasVaultFlag()) {
            return true;
        }

        return $this->role->has($capability);
    }

    /** A user loaded with only some columns (id, name) is read as without the flag. */
    private function hasVaultFlag(): bool
    {
        return array_key_exists('vault_access', $this->getAttributes()) && $this->vault_access;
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

    /** Sees one money account and no other, but may still send money from it to any account. */
    public function isRestrictedToOwnAccount(): bool
    {
        return $this->own_account_id !== null;
    }

    /**
     * Finance reads attendance like HR does (sessions, presence, monthly
     * summary, holidays, leave, settings) but may only change recorded sessions.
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
