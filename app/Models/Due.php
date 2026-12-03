<?php

namespace App\Models;

use App\Enums\Capability;
use App\Enums\Direction;
use App\Enums\DueKind;
use App\Enums\DueStatus;
use App\Enums\RenewalDeclineReason;
use App\Enums\RenewalState;
use App\Enums\Role;
use App\Models\Concerns\Auditable;
use App\Support\AlgerianDate;
use Carbon\CarbonImmutable;
use Database\Factories\DueFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/**
 * @property int $id
 * @property DueKind $kind
 * @property Direction $direction
 * @property int|null $contract_id
 * @property int|null $client_id
 * @property int|null $supplier_id
 * @property int|null $employee_id
 * @property int|null $milestone_id
 * @property int|null $category_id
 * @property CarbonImmutable|null $period
 * @property CarbonImmutable|null $due_on Null only for a milestone still waiting for delivery.
 * @property int $amount_due_cents
 * @property int $amount_paid_cents
 * @property DueStatus $status
 * @property string|null $description
 * @property string|null $canceled_reason
 * @property bool $canceled_by_contract
 * @property RenewalState|null $renewal_state Where the renewal stands with the client (07).
 * @property CarbonImmutable|null $renewal_state_at
 * @property RenewalDeclineReason|null $renewal_decline_reason
 */
#[Fillable([
    'kind',
    'direction',
    'contract_id',
    'client_id',
    'supplier_id',
    'employee_id',
    'milestone_id',
    'category_id',
    'period',
    'due_on',
    'amount_due_cents',
    'amount_paid_cents',
    'status',
    'description',
    'canceled_reason',
    'canceled_by_contract',
    'renewal_state',
    'renewal_state_at',
    'renewal_decline_reason',
])]
class Due extends Model
{
    /** @use HasFactory<DueFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'kind' => DueKind::class,
            'direction' => Direction::class,
            'contract_id' => 'integer',
            'client_id' => 'integer',
            'supplier_id' => 'integer',
            'employee_id' => 'integer',
            'milestone_id' => 'integer',
            'category_id' => 'integer',
            'period' => 'immutable_date',
            'due_on' => 'immutable_date',
            'amount_due_cents' => 'integer',
            'amount_paid_cents' => 'integer',
            'status' => DueStatus::class,
            'canceled_by_contract' => 'boolean',
            'renewal_state' => RenewalState::class,
            'renewal_state_at' => 'immutable_datetime',
            'renewal_decline_reason' => RenewalDeclineReason::class,
        ];
    }

    /** @return BelongsTo<Contract, $this> */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<Milestone, $this> */
    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<DuePostponement, $this> */
    public function postponements(): HasMany
    {
        return $this->hasMany(DuePostponement::class);
    }

    /**
     * Dues are company-wide; only the salary permission and the account manager role narrow them.
     *
     * @param  Builder<Due>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        // Salary dues exist only for people who may see salaries. Everyone else gets
        // them filtered out at the query, so they cannot appear in any list or total.
        if (! $user->can('view-salaries')) {
            $query->whereNull($this->qualifyColumn('employee_id'));
        }

        // Without billing access no due is visible at all.
        if (! $user->hasCapability(Capability::BillingView)) {
            $query->whereRaw('1 = 0');

            return;
        }

        // Account managers deal with clients only: no supplier or expense dues, and
        // nothing of a deleted client.
        if (! $user->hasCapability(Capability::CostsManage)) {
            $query->whereHas('client');
        }
    }

    /**
     * Eager-load everything a due row shows, so a list never lazy-loads a party.
     *
     * @param  Builder<Due>  $query
     */
    public function scopeWithParties(Builder $query): void
    {
        $query->with([
            'client:id,name',
            'supplier:id,name',
            'employee:id,name',
        ]);
    }

    /** The client, supplier or employee this due is with. Needs the relations loaded (see withParties). */
    public function partyName(): string
    {
        return $this->client->name ?? $this->supplier->name ?? $this->employee->name ?? '';
    }

    public function partyType(): string
    {
        return match (true) {
            $this->client_id !== null => 'client',
            $this->supplier_id !== null => 'supplier',
            $this->employee_id !== null => 'employee',
            default => 'none',
        };
    }

    /** True for a milestone still waiting for delivery: it has no date, so no time-based tab holds it. */
    public function isWaitingForDelivery(): bool
    {
        return $this->due_on === null;
    }

    public function isOverdue(): bool
    {
        return $this->status->isOpen()
            && $this->due_on !== null
            && $this->due_on->lt(AlgerianDate::today());
    }

    public function remainingCents(): int
    {
        return max(0, $this->amount_due_cents - $this->amount_paid_cents);
    }

    /** An overpayment, shown as a credit on the due and never applied elsewhere. */
    public function creditCents(): int
    {
        return max(0, $this->amount_paid_cents - $this->amount_due_cents);
    }

    /**
     * Whether this belongs to a client that still exists: a soft-deleted client's records
     * are hidden from account managers. Uses the loaded relation when there is one, so a
     * list never lazy-loads it.
     */
    public function hasLiveClient(): bool
    {
        if ($this->client_id === null) {
            return false;
        }

        return $this->relationLoaded('client')
            ? $this->client !== null
            : $this->client()->exists();
    }

    public function forceDelete(): ?bool
    {
        throw new LogicException(__('Dues are soft-deleted and cannot be permanently deleted.'));
    }
}
