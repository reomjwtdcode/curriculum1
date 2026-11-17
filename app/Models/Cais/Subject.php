<?php

namespace App\Models\Cais;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subject extends CaisModel
{
    protected $table = 'tbl_subjects';

    protected $primaryKey = 'id';

    public $timestamps = true;

    protected $fillable = ['curriculum_id', 'course_id', 'college_id', 'code', 'description', 'units', 'year', 'semester', 'pre_req_subject'];

    /** The CAIS curriculum this subject belongs to. */
    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class, 'curriculum_id');
    }
}
