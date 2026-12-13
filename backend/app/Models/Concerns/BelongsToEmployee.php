<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** For models with a user_id: limit rows to the employees an admin-panel user may see. */
trait BelongsToEmployee
{
    public function scopeVisibleTo(Builder $query, User $viewer): Builder
    {
        if ($viewer->isAdmin()) {
            return $query;
        }

        return $query->whereIn($this->qualifyColumn('user_id'), User::query()->visibleTo($viewer)->select('id'));
    }
}
