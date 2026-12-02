<?php

namespace App\Actions\Payments;

use App\Data\PaymentInput;
use App\Enums\PaymentMethod;
use App\Models\Due;
use App\Models\Payment;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records money that was paid before Khazna existed. It is an ordinary payment with its
 * ledger entry, so every rule on dues and payments still holds, but it goes into the
 * History account, which no balance, report or forecast counts.
 */
class SettleDueBeforeKhazna
{
    public function __construct(
        private readonly ResolveHistoryAccount $historyAccount,
        private readonly RecordPayment $recordPayment,
    ) {}

    public function handle(User $actor, Due $due, int $amountCents, string $paidOn, ?string $notes = null): Payment
    {
        return DB::transaction(function () use ($actor, $due, $amountCents, $paidOn, $notes): Payment {
            $remaining = Due::query()->lockForUpdate()->findOrFail($due->id)->remainingCents();

            // Unlike a real payment there is no credit to keep: history only settles what was owed.
            if ($amountCents > $remaining) {
                throw ValidationException::withMessages([
                    'amount_cents' => __('At most :remaining remains on this due.', [
                        'remaining' => Money::fromCents($remaining)->format(),
                    ]),
                ]);
            }

            return $this->recordPayment->handle($actor, $due, new PaymentInput(
                amountCents: $amountCents,
                accountId: $this->historyAccount->handle($actor)->id,
                method: PaymentMethod::Historical,
                paidOn: $paidOn,
                reference: null,
                notes: $notes,
                receipt: null,
                confirmOverpayment: false,
            ));
        });
    }
}
