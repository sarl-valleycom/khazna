<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\Employee;
use App\Models\User;

/**
 * Only the owner opens and manages the people. What they earn is a separate
 * permission (the `view-salaries` gate), so a finance user granted it still
 * runs payroll without seeing the employee pages.
 */
class EmployeePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasCapability(Capability::TeamManage);
    }

    public function view(User $user, Employee $employee): bool
    {
        return $this->canSee($user, $employee);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Employee $employee): bool
    {
        return $this->canSee($user, $employee);
    }

    /** Changing what someone earns needs the salary permission. */
    public function setSalary(User $user, Employee $employee): bool
    {
        return $this->salaryAccess($user, $employee);
    }

    /**
     * Reading what someone earns (their payslip). Today it needs the same thing
     * as changing it. It is its own ability so that either rule can be
     * tightened later without silently changing the other.
     */
    public function viewSalary(User $user, Employee $employee): bool
    {
        return $this->salaryAccess($user, $employee);
    }

    /** Employees are company-wide, so the salary permission alone decides. */
    private function salaryAccess(User $user, Employee $employee): bool
    {
        return $user->can('view-salaries');
    }

    /** Employees are company-wide: the role alone decides. */
    private function canSee(User $user, Employee $employee): bool
    {
        return $this->viewAny($user);
    }
}
