<?php

namespace App\Actions\Renewals;

use App\Actions\Dues\GenerateDues;
use App\Enums\DueStatus;
use App\Models\Contract;
use App\Models\Due;
use App\Support\Renewals\NextRenewal;
use Illuminate\Validation\ValidationException;

/**
 * The due a renewal action works on. A renewal is a contract and a date; acting on one that
 * is further ahead than the dues generation window creates its due then, exactly as the
 * nightly run would. A date that is no longer the contract's next renewal is refused, so a
 * page left open does not act on the wrong period.
 */
class LocateRenewal
{
    public function __construct(
        private readonly NextRenewal $next,
        private readonly GenerateDues $dues,
    ) {}

    /** Call inside the caller's transaction: the due comes back locked. */
    public function due(Contract $contract, string $renewalOn): Due
    {
        $on = $this->next->forContract($contract);

        if ($on === null || $on->toDateString() !== $renewalOn) {
            throw ValidationException::withMessages([
                'renewal' => __('This renewal changed since the page was loaded. Reload the page and try again.'),
            ]);
        }

        $due = Due::query()
            ->where('contract_id', $contract->id)
            ->whereIn('status', [DueStatus::Pending->value, DueStatus::Partial->value])
            ->whereDate('due_on', $renewalOn)
            ->orderBy('id')
            ->lockForUpdate()
            ->first() ?? $this->dues->ensurePeriod($contract, $on);

        if (! $due->status->isOpen()) {
            throw ValidationException::withMessages([
                'renewal' => __('The due of this renewal was already settled or canceled. Look at the contract.'),
            ]);
        }

        return $due;
    }
}
