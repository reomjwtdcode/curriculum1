<?php

namespace Tests\Feature;

use App\Models\Cais\UndecidedMajor;
use App\Services\Curriculum\Catalog\EffectiveCurricula;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Curriculum per major (docs/superpowers/specs/2026-12-06-curriculum-per-major-design.md). */
class EffectiveCurriculaTest extends TestCase
{
    private const MIGRATION = 'migrations/cais/2026_12_06_000001_add_major_to_curriculum_versions.php';

    public function test_migration_copies_each_curriculum_major_from_its_publication(): void
    {
        // TestCase already inserts the fictional tbl_course (1001+) and tbl_major (5001+) rows.
        $this->migrate('down');
        foreach ([1 => 5001, 2 => null] as $curriculumId => $majorId) {
            $this->cais()->table('tbl_curriculum')->insert(['id' => $curriculumId, 'code' => 'C'.$curriculumId]);
            $this->cais()->table('curriculum_versions')->insert([
                'curriculum_id' => $curriculumId, 'course_id' => 1001, 'version_number' => 1, 'status' => 0,
            ]);
            $this->cais()->table('curriculum_publications')->insert([
                'record_id' => 'manual-'.$curriculumId, 'record_hash' => 'hash', 'curriculum_id' => $curriculumId,
                'course_id' => 1001, 'major_id' => $majorId, 'source_record' => '{}', 'subject_ids' => '[]',
            ]);
        }

        $this->migrate('up');

        $this->assertSame(5001, (int) $this->cais()->table('curriculum_versions')->where('curriculum_id', 1)->value('major_id'));
        $this->assertNull($this->cais()->table('curriculum_versions')->where('curriculum_id', 2)->value('major_id'));
        $this->assertTrue($this->cais()->getSchemaBuilder()->hasTable('curriculum_undecided_majors'));
    }

    public function test_migration_rolls_back_cleanly(): void
    {
        $this->migrate('down');

        $this->assertFalse($this->cais()->getSchemaBuilder()->hasColumn('curriculum_versions', 'major_id'));
        $this->assertFalse($this->cais()->getSchemaBuilder()->hasTable('curriculum_undecided_majors'));
    }

    public function test_each_major_gets_its_own_curriculum(): void
    {
        $this->usable(1, 1001, 5001);
        $this->usable(2, 1001, 5002);

        $this->assertSame(1, $this->rule()->forStudent(1001, 5001));
        $this->assertSame(2, $this->rule()->forStudent(1001, 5002));
    }

    public function test_the_newest_usable_version_of_a_major_wins(): void
    {
        $this->usable(1, 1001, 5001);
        $this->usable(2, 1001, 5001, status: 0);
        $this->usable(3, 1001, 5001);

        $this->assertSame(3, $this->rule()->forStudent(1001, 5001));
        $this->cais()->table('curriculum_versions')->where('curriculum_id', 3)->update(['status' => 0]);
        $this->assertSame(1, $this->rule()->forStudent(1001, 5001));
    }

    public function test_a_major_with_nothing_usable_gets_nothing(): void
    {
        $this->usable(1, 1001, 5001);
        $this->usable(2, 1001, 5002, status: 0);

        $this->assertNull($this->rule()->forStudent(1001, 5002));
    }

    public function test_a_curriculum_without_a_major_serves_every_student(): void
    {
        $this->usable(4, 1002, null);

        $this->assertSame(4, $this->rule()->forStudent(1002, null));
        $this->assertSame(4, $this->rule()->forStudent(1002, 5009));
    }

    public function test_students_without_a_major_follow_the_chosen_major(): void
    {
        $this->usable(1, 1001, 5001);
        $this->usable(2, 1001, 5002);
        UndecidedMajor::create(['course_id' => 1001, 'major_id' => 5002]);

        $this->assertSame(2, $this->rule()->forStudent(1001, null));
    }

    public function test_students_without_a_major_get_nothing_when_none_is_chosen(): void
    {
        $this->usable(1, 1001, 5001);

        $this->assertNull($this->rule()->forStudent(1001, null));
    }

    public function test_newest_usable_is_grouped_by_program_and_major(): void
    {
        $this->usable(1, 1001, 5001);
        $this->usable(2, 1001, 5002);
        $this->usable(4, 1002, null);

        $newest = $this->rule()->newestUsable();
        ksort($newest);
        $this->assertSame(['1001:5001' => 1, '1001:5002' => 2, '1002:-' => 4], $newest);
        $this->assertSame('1002:-', EffectiveCurricula::key(1002, null));
    }

    private function rule(): EffectiveCurricula
    {
        return app(EffectiveCurricula::class);
    }

    /** One CAIS curriculum and its version row; status 1 means usable. */
    private function usable(int $curriculumId, int $courseId, ?int $majorId, int $status = 1): void
    {
        $this->cais()->table('tbl_curriculum')->insert(['id' => $curriculumId, 'code' => 'C'.$curriculumId]);
        $this->cais()->table('curriculum_versions')->insert([
            'curriculum_id' => $curriculumId, 'course_id' => $courseId, 'major_id' => $majorId,
            'version_number' => 1, 'status' => $status,
        ]);
    }

    private function cais(): Connection
    {
        return DB::connection(config('curriculum.connection'));
    }

    /** Runs the migration on the CAIS test connection (migrations use the default connection). */
    private function migrate(string $method): void
    {
        $default = config('database.default');
        config(['database.default' => config('curriculum.connection')]);
        try {
            (require database_path(self::MIGRATION))->{$method}();
        } finally {
            config(['database.default' => $default]);
        }
    }
}
