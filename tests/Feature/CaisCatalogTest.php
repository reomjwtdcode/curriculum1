<?php

namespace Tests\Feature;

use App\Services\Curriculum\Catalog\CaisCatalogReader;
use App\Services\Curriculum\Catalog\CatalogComparison;
use App\Services\Curriculum\Catalog\CatalogExplorer;
use App\Services\Curriculum\Catalog\CatalogRepository;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CaisCatalogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.catalog_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true], 'curriculum.connection' => 'catalog_test', 'curriculum.subject_table' => 'tbl_subjects', 'database.default' => 'catalog_test']);
        DB::purge('catalog_test');
        $schema = Schema::connection('catalog_test');
        $schema->create('tbl_college', function (Blueprint $t) {
            $t->integer('college_id');
            $t->string('college_name');
            $t->string('college_desc');
        });
        $schema->create('tbl_department', function (Blueprint $t) {
            $t->integer('dept_id');
            $t->integer('college_id');
            $t->string('dept_name');
            $t->string('dept_desc');
        });
        $schema->create('tbl_course', function (Blueprint $t) {
            $t->bigInteger('course_id')->primary();
            $t->integer('college_id');
            $t->string('course_name');
            $t->string('course_desc');
        });
        $schema->create('tbl_major', function (Blueprint $t) {
            $t->integer('major_id');
            $t->integer('course_id');
            $t->string('name');
        });
        $schema->create('tbl_curriculum', function (Blueprint $t) {
            $t->integer('id')->primary();
            $t->string('code');
            $t->date('approved_date');
        });
        $schema->create('tbl_subjects', function (Blueprint $t) {
            foreach (['id', 'college_id', 'dept_id', 'course_id', 'units', 'year', 'semester', 'pre_req_unit'] as $field) {
                $t->integer($field)->nullable();
            }
            foreach (['code', 'description', 'pre_req_subject', 'class_type', 'lab_type'] as $field) {
                $t->string($field)->nullable();
            }
        });
        // A subject already used for scheduling must survive the additive migration.
        $schema->create('tbl_class_schedule', function (Blueprint $t) {
            $t->string('schedid');
            $t->integer('subject_code');
        });
        DB::connection('catalog_test')->table('tbl_subjects')->insert(['id' => 999, 'code' => 'EXISTING']);
        DB::connection('catalog_test')->table('tbl_class_schedule')->insert(['schedid' => 'kept', 'subject_code' => 999]);
        $migration = require database_path('migrations/cais/2026_10_07_000001_add_curriculum_version_mapping.php');
        $migration->up();
        $this->assertNull(DB::connection('catalog_test')->table('tbl_subjects')->where('id', 999)->value('curriculum_id'));
        $this->assertSame('EXISTING', DB::connection('catalog_test')->table('tbl_subjects')->where('id', 999)->value('code'));
        $this->assertSame(999, DB::connection('catalog_test')->table('tbl_class_schedule')->value('subject_code'));
        DB::connection('catalog_test')->table('tbl_subjects')->where('id', 999)->delete();
        $statusMigration = require database_path('migrations/cais/2026_10_12_000001_replace_effective_curricula_with_version_status.php');
        $statusMigration->up();
        (require database_path('migrations/cais/2026_12_06_000001_add_major_to_curriculum_versions.php'))->up();
    }

    public function test_empty_database_never_falls_back_to_fictional_records(): void
    {
        $data = app(CaisCatalogReader::class)->load();
        $this->assertSame('empty', $data['status']);
        $this->assertSame([], $data['subjects']);
        $this->assertSame([], $data['programs']);
    }

    public function test_legacy_approval_date_is_not_assumed_to_be_effective_year(): void
    {
        $db = DB::connection('catalog_test');
        $db->table('tbl_course')->insert(['course_id' => 10, 'college_id' => 1, 'course_name' => 'BSIT', 'course_desc' => 'Bachelor of Science in Information Technology']);
        $db->table('tbl_curriculum')->insert(['id' => 5, 'code' => 'IT-CURRICULUM', 'approved_date' => '2024-01-01']);
        $db->table('tbl_subjects')->insert(['id' => 7, 'college_id' => 1, 'dept_id' => 2, 'curriculum_id' => 5, 'course_id' => 10, 'code' => 'IT 101', 'description' => 'Computing', 'units' => 3, 'year' => 1, 'semester' => 1]);
        $data = app(CaisCatalogReader::class)->load();
        $this->assertNull($data['subjects'][0]['effective_year']);
        $this->assertNull($data['subjects'][0]['version']);
        $this->assertSame('unversioned', $data['status']);
        $this->assertSame(1, $db->table('tbl_subjects')->count());

        $db->table('curriculum_versions')->insert(['curriculum_id' => 5, 'course_id' => 10, 'effective_year' => '2020', 'version_number' => 3]);
        $mapped = app(CaisCatalogReader::class)->load();
        $this->assertSame('2020', $mapped['subjects'][0]['effective_year']);
        $this->assertSame(3, $mapped['subjects'][0]['version']);
        $this->assertSame(1, $db->table('tbl_curriculum')->count());
    }

    public function test_import_planning_preserves_existing_program_records(): void
    {
        $db = DB::connection('catalog_test');
        $db->table('tbl_college')->insert(['college_id' => 11, 'college_name' => 'CA', 'college_desc' => 'College of Agriculture']);
        $db->table('tbl_course')->insert(['course_id' => 123, 'college_id' => 11, 'course_name' => 'BSA', 'course_desc' => 'Bachelor of Science in Agriculture']);
        $this->artisan('curriculum:plan-program-import')->expectsOutputToContain('47 program entries prepared')->expectsOutputToContain('existing_program_review')->assertExitCode(0);
        $this->assertSame(1, $db->table('tbl_course')->count());
        $this->assertSame(123, $db->table('tbl_course')->value('course_id'));
    }

    /** The Dec 6 migration (curriculum per major); its index uses the status column. */
    private function majorMigration(): object
    {
        return require database_path('migrations/cais/2026_12_06_000001_add_major_to_curriculum_versions.php');
    }

    private function seedVersions(): void
    {
        $db = DB::connection('catalog_test');
        $db->table('tbl_course')->insert(['course_id' => 10, 'college_id' => 1, 'course_name' => 'BSIT', 'course_desc' => 'Information Technology']);
        foreach ([1 => ['2024', 1], 2 => ['2024', 2], 3 => ['2026', 1]] as $id => [$year, $version]) {
            $db->table('tbl_curriculum')->insert(['id' => $id, 'code' => 'TEST-'.$id, 'approved_date' => '2024-01-01']);
            $db->table('curriculum_versions')->insert(['id' => $id, 'curriculum_id' => $id, 'course_id' => 10, 'effective_year' => $year, 'version_number' => $version, 'status' => 1]);
            $db->table('tbl_subjects')->insert(['id' => $id, 'curriculum_id' => $id, 'course_id' => 10, 'code' => 'IT 101', 'description' => 'Computing revision '.$id, 'units' => 3, 'year' => 1, 'semester' => 1]);
        }
    }

    public function test_highest_eligible_curriculum_id_is_effective_and_history_remains_available(): void
    {
        $this->seedVersions();
        $explorer = app(CatalogExplorer::class);
        $data = $explorer->decorate(app(CaisCatalogReader::class)->load());
        $this->assertSame('connected', $data['status']);
        $this->assertCount(3, $data['subjects']);
        $active = $explorer->filterCurricula($data, ['scope' => 'active']);
        $this->assertSame(['legacy:3:10'], array_column($active, 'id'));
        $this->assertTrue($active[0]['is_latest']);
        $this->assertCount(2, $explorer->filterCurricula($data, ['scope' => 'latest']));
        $this->assertCount(3, $explorer->filterCurricula($data, ['scope' => 'all']));
        $history = app(CatalogComparison::class)->history($data['subjects'], 'code:it 101');
        $this->assertCount(3, $history['records']);
        $this->assertArrayHasKey('title', $history['differences']);
        $this->mock(CatalogRepository::class, fn ($mock) => $mock->shouldReceive('load')->andReturn(app(CaisCatalogReader::class)->load()));
        $this->get('/?scope=active')->assertOk()->assertSee('Active curriculum')
            ->assertViewHas('filteredCurricula', fn ($rows) => count($rows) === 1 && $rows[0]['id'] === 'legacy:3:10');
        $this->get('/?scope=all')->assertOk()->assertViewHas('filteredCurricula', fn ($rows) => count($rows) === 3);
        $this->get('/?view=catalog')->assertOk()->assertViewHas('scope', 'all');
    }

    public function test_effective_selection_is_scoped_to_each_program(): void
    {
        $this->seedVersions();
        $db = DB::connection('catalog_test');
        $db->table('tbl_course')->insert(['course_id' => 20, 'college_id' => 1, 'course_name' => 'OTHER', 'course_desc' => 'Other program']);
        $db->table('tbl_curriculum')->insert(['id' => 100, 'code' => 'OTHER', 'approved_date' => '2024-01-01']);
        $db->table('curriculum_versions')->insert(['id' => 4, 'curriculum_id' => 100, 'course_id' => 20, 'effective_year' => '2024', 'version_number' => 1, 'status' => 1]);
        $db->table('tbl_subjects')->insert(['id' => 20, 'curriculum_id' => 100, 'course_id' => 20, 'code' => 'OTHER 101']);
        $data = app(CaisCatalogReader::class)->load();
        $this->assertSame(['legacy:3:10', 'legacy:100:20'], array_values(array_column(array_filter($data['curricula'], fn ($row) => $row['is_active']), 'id')));
    }

    public function test_effective_selection_is_scoped_to_each_major(): void
    {
        $this->seedVersions(); // Course 10, curricula 1-3 saved without a major; 3 is the Active one.
        $db = DB::connection('catalog_test');
        foreach ([4 => [1, '2027'], 5 => [2, '2028']] as $id => [$major, $year]) {
            $db->table('tbl_curriculum')->insert(['id' => $id, 'code' => 'MAJOR-'.$major, 'approved_date' => '2024-01-01']);
            $db->table('curriculum_versions')->insert(['id' => $id, 'curriculum_id' => $id, 'course_id' => 10, 'major_id' => $major, 'effective_year' => $year, 'version_number' => 1, 'status' => 1]);
            $db->table('tbl_subjects')->insert(['id' => $id, 'curriculum_id' => $id, 'course_id' => 10, 'code' => 'MAJ 10'.$major]);
        }

        $data = app(CaisCatalogReader::class)->load();

        $active = array_values(array_column(array_filter($data['curricula'], fn ($row) => $row['is_active']), 'id'));
        sort($active);
        $this->assertSame(['legacy:3:10', 'legacy:4:10', 'legacy:5:10'], $active);
    }

    public function test_missing_major_migration_is_reported(): void
    {
        $this->majorMigration()->down();

        $data = app(CaisCatalogReader::class)->load();

        $this->assertSame('unmapped', $data['status']);
        $this->assertSame([], $data['subjects']);
        $this->assertStringContainsString('major migration', $data['message']);
    }

    public function test_duplicate_revision_numbers_within_a_program_and_year_are_rejected(): void
    {
        $this->seedVersions();
        $db = DB::connection('catalog_test');
        $db->table('tbl_curriculum')->insert(['id' => 4, 'code' => 'DUPLICATE', 'approved_date' => '2024-01-01']);
        $this->expectException(QueryException::class);
        $db->table('curriculum_versions')->insert(['curriculum_id' => 4, 'course_id' => 10, 'effective_year' => '2024', 'version_number' => 1]);
    }

    public function test_curriculum_id_takes_precedence_over_mapping_id_year_and_revision(): void
    {
        $this->seedVersions();
        DB::table('curriculum_versions')->where('curriculum_id', 1)
            ->update(['id' => 500, 'effective_year' => '2099', 'version_number' => 99]);
        $data = app(CaisCatalogReader::class)->load();
        $effective = array_values(array_filter($data['curricula'], fn ($row) => $row['is_active']));
        $this->assertSame(['legacy:3:10'], array_column($effective, 'id'));
    }

    public function test_inactive_and_unknown_statuses_are_excluded_with_no_eligible_result(): void
    {
        $this->seedVersions();
        DB::table('curriculum_versions')->where('curriculum_id', 3)->update(['status' => 0]);
        $data = app(CaisCatalogReader::class)->load();
        $this->assertSame(['legacy:2:10'], array_values(array_column(array_filter($data['curricula'], fn ($row) => $row['is_active']), 'id')));
        $this->assertCount(3, $data['subjects']);
        DB::table('curriculum_versions')->where('curriculum_id', 2)->update(['status' => 2]);
        $data = app(CaisCatalogReader::class)->load();
        $this->assertSame(['legacy:1:10'], array_values(array_column(array_filter($data['curricula'], fn ($row) => $row['is_active']), 'id')));
        DB::table('curriculum_versions')->where('curriculum_id', 1)->update(['status' => 0]);
        $data = app(CaisCatalogReader::class)->load();
        $this->assertSame([], array_values(array_filter($data['curricula'], fn ($row) => $row['is_active'])));
        $this->assertCount(3, $data['subjects']);
    }

    public function test_effectivity_is_not_guessed_from_curricula_with_subjects_only(): void
    {
        $this->seedVersions();
        DB::table('tbl_curriculum')->insert(['id' => 4, 'code' => 'NO-SUBJECTS-YET', 'approved_date' => '2024-01-01']);
        DB::table('curriculum_versions')->insert(['curriculum_id' => 4, 'course_id' => 10, 'effective_year' => '2027', 'version_number' => 1, 'status' => 1]);
        $data = app(CaisCatalogReader::class)->load();
        $this->assertSame([], array_values(array_filter($data['curricula'], fn ($row) => $row['is_active'])));
        $this->assertCount(3, $data['subjects']);
    }

    public function test_status_migration_retains_previous_selection_and_subject_schedule_records(): void
    {
        $migration = require database_path('migrations/cais/2026_10_12_000001_replace_effective_curricula_with_version_status.php');
        $this->majorMigration()->down(); // Newest first, as a real rollback runs.
        $migration->down();
        DB::table('tbl_course')->insert(['course_id' => 10, 'college_id' => 1, 'course_name' => 'BSIT', 'course_desc' => 'Information Technology']);
        foreach ([1, 2] as $id) {
            DB::table('tbl_curriculum')->insert(['id' => $id, 'code' => 'OLD-'.$id, 'approved_date' => '2024-01-01']);
            DB::table('curriculum_versions')->insert(['id' => $id, 'curriculum_id' => $id, 'course_id' => 10, 'effective_year' => '2024', 'version_number' => $id]);
            DB::table('tbl_subjects')->insert(['id' => $id, 'curriculum_id' => $id, 'course_id' => 10, 'code' => 'IT 101']);
        }
        DB::table('effective_curricula')->insert(['course_id' => 10, 'curriculum_version_id' => 1]);
        DB::table('tbl_class_schedule')->insert(['schedid' => 'old-offering', 'subject_code' => 1]);
        $migration->up();
        $this->majorMigration()->up();
        $this->assertFalse(Schema::hasTable('effective_curricula'));
        $this->assertSame(1, DB::table('curriculum_versions')->where('id', 1)->value('status'));
        $this->assertSame(0, DB::table('curriculum_versions')->where('id', 2)->value('status'));
        $this->assertSame([1, 2], DB::table('tbl_subjects')->orderBy('id')->pluck('id')->all());
        $this->assertSame(1, DB::table('tbl_class_schedule')->where('schedid', 'old-offering')->value('subject_code'));
        $data = app(CaisCatalogReader::class)->load();
        $this->assertSame(['legacy:1:10'], array_values(array_column(array_filter($data['curricula'], fn ($row) => $row['is_active']), 'id')));
    }

    public function test_missing_status_migration_is_reported_without_using_legacy_selection(): void
    {
        $migration = require database_path('migrations/cais/2026_10_12_000001_replace_effective_curricula_with_version_status.php');
        $this->majorMigration()->down(); // Newest first, as a real rollback runs.
        $migration->down();
        $data = app(CaisCatalogReader::class)->load();
        $this->assertSame('unmapped', $data['status']);
        $this->assertSame([], $data['subjects']);
        $this->assertStringContainsString('version-status migration', $data['message']);
    }

    public function test_rollback_reconstructs_the_effective_selection_without_touching_history(): void
    {
        $this->seedVersions();
        DB::table('curriculum_versions')->where('curriculum_id', 3)->update(['status' => 0]);
        $migration = require database_path('migrations/cais/2026_10_12_000001_replace_effective_curricula_with_version_status.php');
        $this->majorMigration()->down(); // Newest first, as a real rollback runs.
        $migration->down();
        $this->assertSame(2, DB::table('effective_curricula')->where('course_id', 10)->value('curriculum_version_id'));
        $this->assertFalse(Schema::hasColumn('curriculum_versions', 'status'));
        $this->assertSame([1, 2, 3], DB::table('tbl_subjects')->orderBy('id')->pluck('id')->all());
    }

    public function test_mixed_mapped_and_unmapped_subjects_are_reported_without_guessing(): void
    {
        $this->seedVersions();
        DB::connection('catalog_test')->table('tbl_subjects')->insert(['id' => 8, 'course_id' => 10, 'code' => 'UNKNOWN']);
        $data = app(CaisCatalogReader::class)->load();
        $this->assertSame('unversioned', $data['status']);
        $unmapped = collect($data['subjects'])->firstWhere('code', 'UNKNOWN');
        $this->assertNull($unmapped['version']);
        $this->assertNull($unmapped['effective_year']);
        $this->assertFalse($unmapped['is_active']);
    }
}
