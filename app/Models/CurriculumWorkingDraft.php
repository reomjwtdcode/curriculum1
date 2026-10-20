<?php

namespace App\Models;

class CurriculumWorkingDraft extends \Illuminate\Database\Eloquent\Model
{
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['id', 'user_id', 'program_key', 'payload'];
    protected $casts = ['payload' => 'array'];

    public function getConnectionName()
    {
        return config('curriculum_access.connection') ?: parent::getConnectionName();
    }
}
