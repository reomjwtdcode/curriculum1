<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CurriculumProgramMajor extends Model
{
    use SoftDeletes;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'program_request_id', 'entry_key', 'name', 'name_key', 'position', 'major_id'];

    protected $casts = ['position' => 'integer', 'major_id' => 'integer'];

    public function getConnectionName()
    {
        return config('curriculum_access.connection') ?: parent::getConnectionName();
    }

    public function programRequest(): BelongsTo
    {
        return $this->belongsTo(CurriculumProgramRequest::class, 'program_request_id');
    }
}
