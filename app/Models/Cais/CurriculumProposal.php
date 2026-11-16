<?php

namespace App\Models\Cais;

use App\Models\Cais\Concerns\StoresRecordFieldsInColumns;

class CurriculumProposal extends CaisModel
{
    use StoresRecordFieldsInColumns;

    protected $fillable = ['record_id', 'course_id', 'major_id', 'open_series_id', 'official_record_id', 'source_record'];

    protected $casts = ['source_record' => 'array', 'version' => 'integer'];

    public function scopeOpen($query)
    {
        return $query->whereNull('official_record_id')->whereNull('removed_at');
    }
}
