<?php

namespace App\Models;

class Permission extends \Spatie\Permission\Models\Permission
{
    protected $fillable = ['name', 'guard_name'];

    /** The access database connection (config `curriculum_access.connection`) when one is set. */
    public function getConnectionName()
    {
        return config('curriculum_access.connection') ?: parent::getConnectionName();
    }
}
