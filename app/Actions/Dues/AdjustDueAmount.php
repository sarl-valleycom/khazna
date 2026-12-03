<?php

namespace App\Actions\Dues;

use App\Actions\Payments\RecalculateDue;
use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Models\Due;
use App\Support\AuditContext;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes what is owed on an open due, with a reason (BIL-04). Used when a contract's lines
 * change after some dues were already generated: those keep their amount unless someone
 * decides otherwise, here. Never below what was already paid on it.
 */
class AdjustDueAmount
{
    public function __construct(
        private readonly RecalculateDue $recalculate,
        private readonly TimelineWriter $timeline,
    ) {}

    public function handle(Due $due, int $amountCents, string $reason): Due
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('Say why the amount changes.')]);
        }

        return DB::transaction(function () use ($due, $amountCents, $reason): Due {
            $due = Due::query()->lockForUpdate()->findOrFail($due->id);

            if (! $due->status->isOpen()) {
                throw ValidationException::withMessages(['amount_cents' => __('Only an open due can be adjusted.')]);
            }

            if ($amountCents < $due->amount_paid_cents) {
                throw ValidationException::withMessages(['amount_cents' => __(':paid has already been paid on this due: it cannot owe less.', [
                    'paid' => Money::fromCents($due->amount_paid_cents)->format(),
                ])]);
            }

            if ($amountCents === $due->amount_due_cents) {
                return $due;
            }

            $previous = $due->amount_due_cents;

            app(AuditContext::class)->withReason($reason, fn () => $due->update(['amount_due_cents' => $amountCents]));
            app(AuditContext::class)->withReason($reason, fn () => $this->recalculate->handle($due));

            $this->timeline->record(ClientEventType::DueAdjusted, $due->client_id, $due, [
                'due_on' => $due->due_on?->toDateString(),
                'from_cents' => $previous,
                'to_cents' => $amountCents,
                'reason' => $reason,
            ]);

            return $due;
        });
    }
}
