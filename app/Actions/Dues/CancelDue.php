<?php

namespace App\Actions\Dues;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\DueStatus;
use App\Models\Due;
use App\Support\AuditContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelDue
{
    public function handle(Due $due, string $reason): Due
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => __('Enter a reason.'),
            ]);
        }

        return DB::transaction(function () use ($due, $reason): Due {
            $due = Due::query()->lockForUpdate()->findOrFail($due->id);

            if (! $due->status->isOpen()) {
                throw ValidationException::withMessages([
                    'reason' => __('Only open dues can be canceled.'),
                ]);
            }

            if ($due->amount_paid_cents > 0) {
                throw ValidationException::withMessages([
                    'reason' => __('This due has payments on it. Reverse them first, or leave it open until it is settled.'),
                ]);
            }

            app(AuditContext::class)->withReason($reason, fn () => $due->update([
                'status' => DueStatus::Canceled,
                'canceled_reason' => $reason,
            ]));

            app(TimelineWriter::class)->record(ClientEventType::DueCanceled, $due->client_id, $due, [
                'due_on' => $due->due_on?->toDateString(),
                'amount_cents' => $due->amount_due_cents,
                'reason' => $reason,
            ]);

            return $due->refresh();
        });
    }
}
