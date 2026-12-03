<?php

namespace App\Actions\Deadlines;

use App\Enums\DeadlineStatus;
use App\Models\ServiceDeadline;
use App\Models\User;
use App\Support\AlgerianDate;
use App\Support\AuditContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A deadline that is not ours to act on ("the client renews it himself"), with the reason (DL-02). */
class DismissDeadline
{
    public function handle(User $actor, ServiceDeadline $deadline, string $reason): ServiceDeadline
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('Say why.')]);
        }

        return DB::transaction(function () use ($actor, $deadline, $reason): ServiceDeadline {
            $deadline = ServiceDeadline::query()->lockForUpdate()->findOrFail($deadline->id);

            if (! $deadline->status->isPending()) {
                throw ValidationException::withMessages(['reason' => __('This deadline was already handled or dismissed.')]);
            }

            app(AuditContext::class)->withReason($reason, fn () => $deadline->forceFill([
                'status' => DeadlineStatus::Dismissed,
                'handled_on' => AlgerianDate::todayString(),
                'handled_by' => $actor->id,
                'handled_note' => $reason,
            ])->save());

            return $deadline;
        });
    }
}
