<?php

namespace App\Actions\Dues;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\DueStatus;
use App\Models\Contract;
use App\Models\Due;
use App\Support\AlgerianDate;
use App\Support\AuditContext;

class CancelOpenFutureDues
{
    /**
     * Cancel a contract's future dues that nobody has paid anything on. A due
     * with a payment is real money owed, so it stays open: reverse the payment
     * or settle it first.
     */
    public function handle(Contract $contract, string $reason): int
    {
        $reason = trim($reason);

        $dues = Due::query()
            ->where('contract_id', $contract->id)
            ->where('status', DueStatus::Pending)
            ->where('amount_paid_cents', 0)
            // Future dues, and milestones still waiting for delivery (no date yet).
            ->where(fn ($query) => $query->whereNull('due_on')->orWhereDate('due_on', '>', AlgerianDate::todayString()))
            ->lockForUpdate()
            ->get();

        foreach ($dues as $due) {
            app(AuditContext::class)->withReason($reason, fn () => $due->update([
                'status' => DueStatus::Canceled,
                'canceled_reason' => $reason,
                'canceled_by_contract' => true,
            ]));
        }

        // One event for the whole schedule change, not one per due.
        if ($dues->isNotEmpty()) {
            $first = $dues->first();
            app(TimelineWriter::class)->record(ClientEventType::DueCanceled, $contract->client_id, $contract, [
                'count' => $dues->count(),
                'due_on' => $first->due_on?->toDateString(),
                'amount_cents' => $first->amount_due_cents,
                'reason' => $reason,
            ]);
        }

        return $dues->count();
    }
}
