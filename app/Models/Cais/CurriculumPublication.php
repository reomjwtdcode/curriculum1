<?php

namespace App\Models\Cais;

use App\Models\Cais\Concerns\StoresRecordFieldsInColumns;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CurriculumPublication extends CaisModel
{
    use StoresRecordFieldsInColumns;

    protected $table = 'curriculum_publications';

    protected $primaryKey = 'id';

    public $timestamps = true;

    protected $fillable = ['record_id', 'record_hash', 'curriculum_id', 'course_id', 'major_id', 'source_record', 'subject_ids'];

    protected $casts = ['source_record' => 'array', 'subject_ids' => 'array', 'version' => 'integer'];

    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class, 'curriculum_id');
    }
}
