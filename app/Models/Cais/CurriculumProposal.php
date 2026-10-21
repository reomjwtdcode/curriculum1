<?php

namespace App\Models\Cais;

class CurriculumProposal extends CaisModel
{
    protected $fillable = ['record_id', 'course_id', 'major_id', 'open_series_id', 'official_record_id', 'source_record'];

    protected $casts = ['source_record' => 'array'];

    public function scopeOpen($query)
    {
        return $query->whereNull('official_record_id')->whereNull('removed_at');
    }
}
