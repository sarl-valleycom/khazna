<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Enums\Direction;
use App\Enums\DueKind;
use App\Models\Due;
use App\Models\User;

class DuePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasCapability(Capability::BillingView);
    }

    public function view(User $user, Due $due): bool
    {
        return $this->canSee($user, $due);
    }

    public function create(User $user): bool
    {
        return $user->hasCapability(Capability::BillingView);
    }

    /** A milestone due waiting for delivery has no date to move yet: delivering it sets one. */
    public function postpone(User $user, Due $due): bool
    {
        return $this->canSee($user, $due) && $due->status->isOpen() && $due->due_on !== null;
    }

    /** Anyone who sees a due may record a payment on it. */
    public function pay(User $user, Due $due): bool
    {
        return $this->canSee($user, $due) && $due->status->isOpen();
    }

    /**
     * Recording that money was paid before Khazna closes a due without any cash moving,
     * so it is kept to the people who answer for the books: the owner and finance.
     */
    public function recordHistory(User $user): bool
    {
        return $user->hasCapability(Capability::BillingManage);
    }

    public function settleBeforeKhazna(User $user, Due $due): bool
    {
        return $this->recordHistory($user) && $this->pay($user, $due);
    }

    /**
     * Changing what is owed on an open due of a recurring contract, with a reason (BIL-04):
     * the people who answer for the books. A project's dues follow its milestones instead.
     */
    public function adjust(User $user, Due $due): bool
    {
        return $user->hasCapability(Capability::BillingManage)
            && $this->canSee($user, $due)
            && $due->status->isOpen()
            && $due->contract_id !== null
            && $due->kind !== DueKind::Project;
    }

    /** A reminder asks a client to pay us, so it only exists for money coming in. */
    public function remind(User $user, Due $due): bool
    {
        return $due->direction === Direction::In
            && $this->canSee($user, $due)
            && $due->status->isOpen();
    }

    /** A due with payments on it is real money owed: reverse the payments before canceling. */
    public function cancel(User $user, Due $due): bool
    {
        return $this->canSee($user, $due) && $due->status->isOpen() && $due->amount_paid_cents === 0;
    }

    private function canSee(User $user, Due $due): bool
    {
        if ($due->employee_id !== null && ! $user->can('view-salaries')) {
            return false;
        }

        return $user->hasCapability(Capability::BillingView)
            && ($user->hasCapability(Capability::BillingManage) || $due->hasLiveClient());
    }
}
