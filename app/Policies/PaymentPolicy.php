<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function view(User $user, Payment $payment): bool
    {
        return $this->canSee($user, $payment);
    }

    /** Only the owner or finance may reverse, and only within their scope. */
    public function reverse(User $user, Payment $payment): bool
    {
        return $user->hasCapability(Capability::BillingManage)
            && $this->canSee($user, $payment)
            && ! $payment->isReversed();
    }

    private function canSee(User $user, Payment $payment): bool
    {
        $due = $payment->due;

        if ($due === null) {
            return false;
        }

        if ($due->employee_id !== null && ! $user->can('view-salaries')) {
            return false;
        }

        // Money belongs to the office of the account it went into.
        if ($user->office_id !== null && $payment->account?->office_id !== $user->office_id) {
            return false;
        }

        return $user->hasCapability(Capability::BillingView)
            && ($user->hasCapability(Capability::BillingManage) || $due->hasLiveClient());
    }
}
