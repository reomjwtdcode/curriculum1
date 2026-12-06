<?php

namespace App\Models\Cais;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CurriculumVersion extends CaisModel
{
    protected $table = 'curriculum_versions';

    protected $primaryKey = 'id';

    public $timestamps = true;

    protected $fillable = ['curriculum_id', 'course_id', 'major_id', 'effective_year', 'version_number', 'status'];

    /** The CAIS curriculum this version mapping belongs to. */
    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class, 'curriculum_id');
    }
}
