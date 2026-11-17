<?php

namespace App\Models\Curriculum;

use Illuminate\Database\Eloquent\Model;

class ProgramAssignment extends Model
{
    protected $table = 'curriculum_program_assignments';

    protected $fillable = ['user_id', 'program_key'];

    /** The access database connection (config `curriculum_access.connection`) when one is set. */
    public function getConnectionName()
    {
        return config('curriculum_access.connection') ?: parent::getConnectionName();
    }
}
