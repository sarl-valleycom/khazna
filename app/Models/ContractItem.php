<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\AlgerianDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a contract: a service (or a setup fee, a discount) at a quantity and a unit
 * price. The contract's amount is the sum of its current lines, kept by SyncContractAmount.
 * A line that stops being billed keeps its row, with the day it stopped in `ends_on`.
 *
 * @property int $id
 * @property int $contract_id
 * @property int|null $service_id
 * @property string $description
 * @property int $quantity
 * @property int $unit_amount_cents
 * @property int $amount_cents
 * @property int|null $included_minutes
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property int $position
 */
#[Fillable([
    'contract_id',
    'service_id',
    'description',
    'quantity',
    'unit_amount_cents',
    'amount_cents',
    'included_minutes',
    'starts_on',
    'ends_on',
    'position',
])]
class ContractItem extends Model
{
    use Auditable;

    protected function casts(): array
    {
        return [
            'contract_id' => 'integer',
            'service_id' => 'integer',
            'quantity' => 'integer',
            'unit_amount_cents' => 'integer',
            'amount_cents' => 'integer',
            'included_minutes' => 'integer',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'position' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Quantity × unit, always: the stored total can never disagree with its parts.
        static::saving(function (self $item): void {
            $item->amount_cents = $item->quantity * $item->unit_amount_cents;
        });
    }

    /** @return BelongsTo<Contract, $this> */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class)->withTrashed();
    }

    /**
     * Lines still billed: no end, or an end later than today.
     *
     * @param  Builder<ContractItem>  $query
     */
    public function scopeCurrent(Builder $query, ?CarbonImmutable $today = null): void
    {
        $day = ($today ?? AlgerianDate::today())->toDateString();

        $query->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>', $day));
    }

    public function isCurrent(?CarbonImmutable $today = null): bool
    {
        return $this->ends_on === null || $this->ends_on->toDateString() > ($today ?? AlgerianDate::today())->toDateString();
    }
}
