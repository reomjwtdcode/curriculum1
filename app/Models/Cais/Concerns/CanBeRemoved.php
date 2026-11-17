<?php

namespace App\Models\Cais\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Curriculum rows are never deleted: "Remove" sets removed_at and hides them.
 * notRemoved() is the one way to ask for the rows that are still visible.
 */
trait CanBeRemoved
{
    /** Only rows that have not been removed (removed_at is empty). */
    public function scopeNotRemoved(Builder $query): Builder
    {
        return $query->whereNull('removed_at');
    }
}
