<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CurriculumProgramAssignment extends Model
{
    protected $fillable = ['user_id', 'program_key'];

    public function getConnectionName()
    {
        return config('curriculum_access.connection') ?: parent::getConnectionName();
    }
}
