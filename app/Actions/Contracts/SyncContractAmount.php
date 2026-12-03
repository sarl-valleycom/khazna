<?php

namespace App\Actions\Contracts;

use App\Models\Contract;
use App\Models\ContractItem;
use App\Support\AuditContext;
use Illuminate\Validation\ValidationException;

/**
 * The only writer of contracts.amount_cents once a contract has lines: the amount is the sum
 * of its current lines. The dues engine keeps reading the amount, so only dues generated
 * afterwards use the new figure; dues already generated keep theirs (FR-CON-04).
 */
class SyncContractAmount
{
    public function handle(Contract $contract): int
    {
        $total = self::total($contract);

        if ($total <= 0) {
            throw ValidationException::withMessages([
                'lines' => __('The contract total must stay above zero. To stop billing, cancel the contract instead.'),
            ]);
        }

        if ($contract->amount_cents !== $total) {
            app(AuditContext::class)->withReason(__('Contract lines changed.'), fn () => $contract->update(['amount_cents' => $total]));
        }

        return $total;
    }

    public static function total(Contract $contract): int
    {
        return (int) ContractItem::query()->where('contract_id', $contract->id)->current()->sum('amount_cents');
    }
}
