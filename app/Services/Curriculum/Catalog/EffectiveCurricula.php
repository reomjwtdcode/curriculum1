<?php

namespace App\Services\Curriculum\Catalog;

use Illuminate\Support\Facades\DB;

/**
 * Marks the newest usable curriculum per program and major (highest tbl_curriculum.id among curriculum_versions rows
 * with status 1), for the catalog's current-curriculum marker (CaisCatalogReader). CAIS picks each student's
 * curriculum itself, from the year in the student's ID number (Dec 8, 2026; docs/curriculum-erd.md).
 */
class EffectiveCurricula
{
    /** The group key used by newestUsable(): "course:major", with "-" for a curriculum saved without a major. */
    public static function key(int $courseId, ?int $majorId): string
    {
        return $courseId.':'.($majorId ?? '-');
    }

    /**
     * The newest usable curriculum ID of every program-and-major group.
     *
     * @return array<string, int> key() => tbl_curriculum.id
     */
    public function newestUsable(): array
    {
        return DB::connection(config('curriculum.connection'))
            ->table(config('curriculum.version_table').' as versions')
            ->join('tbl_curriculum as curricula', 'curricula.id', '=', 'versions.curriculum_id')
            ->where('versions.status', 1)
            ->groupBy('versions.course_id', 'versions.major_id')
            ->select('versions.course_id', 'versions.major_id')->selectRaw('MAX(curricula.id) as curriculum_id')
            ->get()
            ->mapWithKeys(fn ($row) => [
                self::key((int) $row->course_id, $row->major_id === null ? null : (int) $row->major_id) => (int) $row->curriculum_id,
            ])
            ->all();
    }
}
