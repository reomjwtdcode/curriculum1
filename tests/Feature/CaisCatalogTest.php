<?php

namespace Tests\Feature;

use App\Services\Curriculum\CaisCatalogReader;
use App\Services\Curriculum\CatalogRepository;
use App\Services\Curriculum\CatalogExplorer;
use App\Services\Curriculum\CatalogComparison;
use App\Livewire\CurriculumExplorer;
use Illuminate\Database\QueryException;
use Livewire\Livewire;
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
        $this->artisan('curriculum:plan-program-import')->expectsOutputToContain('43 program entries prepared')->expectsOutputToContain('existing_program_review')->assertExitCode(0);
        $this->assertSame(1, $db->table('tbl_course')->count());
        $this->assertSame(123, $db->table('tbl_course')->value('course_id'));
    }

    private function seedVersions(): void
    {
        $db = DB::connection('catalog_test');
        $db->table('tbl_course')->insert(['course_id' => 10, 'college_id' => 1, 'course_name' => 'BSIT', 'course_desc' => 'Information Technology']);
        foreach ([1 => ['2024', 1], 2 => ['2024', 2], 3 => ['2026', 1]] as $id => [$year, $version]) {
            $db->table('tbl_curriculum')->insert(['id' => $id, 'code' => 'TEST-'.$id, 'approved_date' => '2024-01-01']);
            $db->table('curriculum_versions')->insert(['id' => $id, 'curriculum_id' => $id, 'course_id' => 10, 'effective_year' => $year, 'version_number' => $version]);
            $db->table('tbl_subjects')->insert(['id' => $id, 'curriculum_id' => $id, 'course_id' => 10, 'code' => 'IT 101', 'description' => 'Computing revision '.$id, 'units' => 3, 'year' => 1, 'semester' => 1]);
        }
        $db->table('effective_curricula')->insert(['course_id' => 10, 'curriculum_version_id' => 1]);
    }

    public function test_active_version_is_explicit_and_history_remains_available(): void
    {
        $this->seedVersions();
        $explorer = app(CatalogExplorer::class);
        $data = $explorer->decorate(app(CaisCatalogReader::class)->load());
        $this->assertSame('connected', $data['status']);
        $this->assertCount(3, $data['subjects']);
        $active = $explorer->filterCurricula($data, ['scope' => 'active']);
        $this->assertSame(['legacy:1:10'], array_column($active, 'id'));
        $this->assertFalse($active[0]['is_latest']);
        $this->assertCount(2, $explorer->filterCurricula($data, ['scope' => 'latest']));
        $this->assertCount(3, $explorer->filterCurricula($data, ['scope' => 'all']));
        $history = app(CatalogComparison::class)->history($data['subjects'], 'code:it 101');
        $this->assertCount(3, $history['records']);
        $this->assertArrayHasKey('title', $history['differences']);

        $this->mock(CatalogRepository::class, fn ($mock) => $mock->shouldReceive('load')->andReturn(app(CaisCatalogReader::class)->load()));
        Livewire::test(CurriculumExplorer::class)
            ->set('scope', 'active')
            ->assertSee('Active curriculum')
            ->assertViewHas('filteredCurricula', fn ($rows) => count($rows) === 1 && $rows[0]['version'] === 1)
            ->set('scope', 'all')
            ->assertViewHas('filteredCurricula', fn ($rows) => count($rows) === 3)
            ->call('switchTab', 'catalog')->assertSet('scope', 'all');
    }

    public function test_active_selection_cannot_reference_another_programs_version(): void
    {
        $this->seedVersions();
        $db = DB::connection('catalog_test');
        $db->table('tbl_course')->insert(['course_id' => 20, 'college_id' => 1, 'course_name' => 'OTHER', 'course_desc' => 'Other program']);
        $this->expectException(QueryException::class);
        $db->table('effective_curricula')->insert(['course_id' => 20, 'curriculum_version_id' => 1]);
    }

    public function test_duplicate_revision_numbers_within_a_program_and_year_are_rejected(): void
    {
        $this->seedVersions();
        $db = DB::connection('catalog_test');
        $db->table('tbl_curriculum')->insert(['id' => 4, 'code' => 'DUPLICATE', 'approved_date' => '2024-01-01']);
        $this->expectException(QueryException::class);
        $db->table('curriculum_versions')->insert(['curriculum_id' => 4, 'course_id' => 10, 'effective_year' => '2024', 'version_number' => 1]);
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
