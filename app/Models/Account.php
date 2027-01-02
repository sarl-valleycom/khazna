<?php

namespace App\Models;

use App\Enums\AccountType;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasVisibility;
use Carbon\CarbonImmutable;
use Database\Factories\AccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place money lives: a cash box, a CCP or bank account. The balance is never
 * stored. It is the opening balance plus the sum of the account's entries.
 *
 * @property int $id
 * @property int $office_id
 * @property string $name
 * @property AccountType $type
 * @property string $currency
 * @property int $opening_balance_cents
 * @property CarbonImmutable $opening_date
 * @property bool $active
 * @property int|null $balance_cents Only present after withBalance().
 */
#[Fillable(['office_id', 'name', 'type', 'currency', 'opening_balance_cents', 'opening_date', 'active'])]
class Account extends Model
{
    /** @use HasFactory<AccountFactory> */
    use Auditable, HasFactory, HasVisibility;

    protected function casts(): array
    {
        return [
            'office_id' => 'integer',
            'type' => AccountType::class,
            'opening_balance_cents' => 'integer',
            'opening_date' => 'immutable_date',
            'active' => 'boolean',
            'balance_cents' => 'integer',
        ];
    }

    /**
     * Whose money a user may see: their own account when they are held to one, otherwise
     * every account of their office, or all of them. Balances, statements, reports and
     * pickers all go through here or through isVisibleTo(), its twin for a loaded account.
     *
     * @param  Builder<static>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->own_account_id !== null) {
            $query->whereKey($user->own_account_id);
        }

        if ($user->office_id !== null) {
            $query->where($query->qualifyColumn('office_id'), $user->office_id);
        }
    }

    /** Needs id and office_id loaded. */
    public function isVisibleTo(User $user): bool
    {
        return ($user->own_account_id === null || $this->id === $user->own_account_id)
            && ($user->office_id === null || $this->office_id === $user->office_id);
    }

    /**
     * Whose payments a user may record, see and reverse: the accounts they see and, for
     * someone held to their own account, their office's History. Payments made before Khazna
     * hold no money, so this shows the payments and never a balance; paymentsVisibleTo() is
     * its twin for a loaded account.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithPaymentsVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $either): Builder => $either
            ->where(fn (Builder $seen): Builder => $seen->visibleTo($user))
            ->when($user->isRestrictedToOwnAccount(), fn (Builder $either): Builder => $either->orWhere(
                fn (Builder $history): Builder => $history->historical()
                    ->when($user->office_id, fn (Builder $history, int $officeId): Builder => $history->where($history->qualifyColumn('office_id'), $officeId)),
            )));
    }

    /** Needs id, office_id and type loaded. */
    public function paymentsVisibleTo(User $user): bool
    {
        return $this->isVisibleTo($user)
            || ($user->isRestrictedToOwnAccount()
                && $this->isHistorical()
                && ($user->office_id === null || $this->office_id === $user->office_id));
    }

    /**
     * Where a user may send money. Someone held to their own account may send it to any
     * account, known to them by name only; everyone else keeps to the accounts they see.
     *
     * @param  Builder<static>  $query
     */
    public function scopeTransferDestinationFor(Builder $query, User $user): void
    {
        if (! $user->isRestrictedToOwnAccount()) {
            $query->visibleTo($user);
        }
    }

    /** @return BelongsTo<Office, $this> */
    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    /** @return HasMany<AccountEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(AccountEntry::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Add `balance_cents` (opening balance plus the net of all entries) to each
     * row from a single subquery, so a list never needs one query per account.
     *
     * @param  Builder<Account>  $query
     */
    public function scopeWithBalance(Builder $query): void
    {
        $query->select('accounts.*')->selectRaw(
            'accounts.opening_balance_cents + COALESCE((
                SELECT SUM(CASE WHEN account_entries.direction = ? THEN account_entries.amount_cents ELSE -account_entries.amount_cents END)
                FROM account_entries
                WHERE account_entries.account_id = accounts.id
            ), 0) AS balance_cents',
            ['in'],
        );
    }

    /** The balance at the end of a day: opening balance plus every entry dated on or before it. */
    public function balanceOn(CarbonImmutable|string $date): int
    {
        $day = $date instanceof CarbonImmutable ? $date->toDateString() : $date;

        $net = (int) $this->entries()
            ->whereDate('entry_date', '<=', $day)
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount_cents ELSE -amount_cents END), 0) AS net")
            ->value('net');

        return $this->opening_balance_cents + $net;
    }

    /**
     * Only accounts where money really lives: leaves out "History (before Khazna)".
     * Every balance, total, report and account picker uses this.
     *
     * @param  Builder<Account>  $query
     */
    public function scopeWithoutHistory(Builder $query): void
    {
        $query->where($query->qualifyColumn('type'), '!=', AccountType::Historical->value);
    }

    /**
     * @param  Builder<Account>  $query
     */
    public function scopeHistorical(Builder $query): void
    {
        $query->where($query->qualifyColumn('type'), AccountType::Historical->value);
    }

    public function isHistorical(): bool
    {
        return $this->type === AccountType::Historical;
    }

    /** @return HasMany<Reconciliation, $this> */
    public function reconciliations(): HasMany
    {
        return $this->hasMany(Reconciliation::class);
    }

    public function balanceCents(): int
    {
        return (int) static::query()->withBalance()->whereKey($this->getKey())->value('balance_cents');
    }

    public function hasEntries(): bool
    {
        return $this->entries()->exists();
    }
}
