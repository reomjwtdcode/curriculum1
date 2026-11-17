<?php

namespace App\Models\Curriculum;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProgramMajor extends Model
{
    use SoftDeletes;

    protected $table = 'curriculum_program_majors';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'program_request_id', 'entry_key', 'name', 'name_key', 'position', 'major_id'];

    protected $casts = ['position' => 'integer', 'major_id' => 'integer'];

    /** The access database connection (config `curriculum_access.connection`) when one is set. */
    public function getConnectionName()
    {
        return config('curriculum_access.connection') ?: parent::getConnectionName();
    }

    /** The program request this major belongs to. */
    public function programRequest(): BelongsTo
    {
        return $this->belongsTo(RequestedProgram::class, 'program_request_id');
    }
}
