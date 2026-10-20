<?php

namespace App\Models;

class Permission extends \Spatie\Permission\Models\Permission
{
    protected $fillable = ['name', 'guard_name'];

    public function getConnectionName()
    {
        return config('curriculum_access.connection') ?: parent::getConnectionName();
    }
}
