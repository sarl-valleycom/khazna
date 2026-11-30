<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One visibility rule for every model: an office-restricted user sees only
 * that office. Models declare which column carries the office.
 *
 * @mixin Model
 */
trait HasVisibility
{
    /**
     * @param  Builder<static>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        /** @var static $model */
        $model = $query->getModel();

        $officeColumn = $model->visibilityOfficeColumn();

        if ($user->office_id !== null && $officeColumn !== null) {
            $query->where($model->qualifyColumn($officeColumn), $user->office_id);
        }
    }

    public function visibilityOfficeColumn(): ?string
    {
        return 'office_id';
    }
}
