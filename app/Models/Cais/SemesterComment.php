<?php

namespace App\Models\Cais;

/** The Department Chair's note on one semester of a draft or returned curriculum (table curriculum_semester_comments). */
class SemesterComment extends CaisModel
{
    protected $table = 'curriculum_semester_comments';

    protected $fillable = ['record_id', 'year_level', 'semester', 'comment', 'updated_by'];

    protected $casts = ['year_level' => 'integer', 'semester' => 'integer'];

    /** "Year 1, First Semester"; semester 3 is "Mid Year/Summer". */
    public static function semesterName(int $yearLevel, int $semester): string
    {
        $name = [1 => 'First Semester', 2 => 'Second Semester', 3 => 'Mid Year/Summer'][$semester] ?? 'Semester '.$semester;

        return 'Year '.$yearLevel.', '.$name;
    }
}
