<?php

namespace App\Services\Curriculum\Catalog;

use App\Models\Cais\UndecidedMajor;
use Illuminate\Support\Facades\DB;

/**
 * Which curriculum CAIS should use, per program and major (Dec 6, 2026; docs/curriculum-erd.md,
 * "Picking a student's curriculum").
 *
 * "Newest usable" is the highest tbl_curriculum.id among a group's curriculum_versions rows with status 1
 * (the Oct 12 rule, now grouped by program and major). For a student in program P with major M (M may be empty):
 * 1. M is set and P has a usable curriculum for M: the newest of those.
 * 2. Otherwise, P has a usable curriculum saved without a major (programs without majors, or BSIT, which keeps its
 *    majors inside one curriculum): the newest of those.
 * 3. Otherwise, M is empty and the Super Admin chose a major for P's undecided students: that major's newest.
 * 4. Otherwise: no curriculum. A student with a declared major never gets another major's curriculum.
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

    /** The curriculum ID for a student of this program and major (null: no major yet), or null for none. */
    public function forStudent(int $courseId, ?int $majorId): ?int
    {
        $newest = $this->newestUsable();
        if ($majorId !== null && isset($newest[self::key($courseId, $majorId)])) {
            return $newest[self::key($courseId, $majorId)];
        }
        if (isset($newest[self::key($courseId, null)])) {
            return $newest[self::key($courseId, null)];
        }
        if ($majorId === null) {
            $undecided = UndecidedMajor::where('course_id', $courseId)->value('major_id');

            return $undecided === null ? null : ($newest[self::key($courseId, (int) $undecided)] ?? null);
        }

        return null;
    }
}
