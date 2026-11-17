<?php

namespace App\Models\Cais;

use App\Models\Cais\Concerns\CanBeRemoved;
use App\Models\Cais\Concerns\StoresRecordFieldsInColumns;

class CurriculumProposal extends CaisModel
{
    use CanBeRemoved;
    use StoresRecordFieldsInColumns;

    protected $fillable = ['record_id', 'course_id', 'major_id', 'open_series_id', 'official_record_id', 'source_record'];

    protected $casts = ['source_record' => 'array', 'version' => 'integer'];

    /** Proposals still being worked on: not yet approved into an official version, and not removed. */
    public function scopeOpen($query)
    {
        return $query->whereNull('official_record_id')->notRemoved();
    }
}
