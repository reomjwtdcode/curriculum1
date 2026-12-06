<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /** In-memory stand-in for the CAIS database, rebuilt empty for every test. */
    protected const CAIS_CONNECTION = 'cais_test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->blockRealDatabases();
        $this->createCaisTables();
        // Existing feature tests exercise content as an authenticated, assigned chair.
        // Authorization tests explicitly replace this identity or sign out.
        $default = config('database.default');
        config([
            'database.connections.role_fixture' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'database.default' => 'role_fixture',
            'curriculum_access.connection' => 'role_fixture',
            'curriculum_access.local_preview' => false,
            // Not from the developer's .env: tests of the module's own login turn it on (Tests\Concerns\OwnLogin).
            'curriculum_access.own_login' => false,
        ]);
        DB::purge('role_fixture');
        foreach ([
            '2014_10_12_000000_create_users_table.php',
            '2026_10_28_000001_add_curriculum_department_to_users.php',
            '2026_11_25_000002_add_login_fields_to_users.php',
            '2026_10_21_000001_create_permission_tables.php',
            '2026_11_25_000001_rename_curriculum_roles.php',
            '2026_10_21_000002_create_curriculum_program_assignments.php',
            '2026_10_21_000003_create_curriculum_working_drafts.php',
            '2026_10_21_000005_create_curriculum_program_requests.php',
            '2026_10_21_000006_create_curriculum_program_majors.php',
            '2026_10_22_000001_add_program_checklist_structure.php',
            '2026_11_23_000001_add_department_to_program_requests.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $this->seed(\Database\Seeders\CurriculumRoleSeeder::class);
        $user = \App\Models\User::create(['name' => 'Test chair', 'email' => 'chair@example.test', 'password' => 'unused-test-password']);
        $user->assignRole(\App\Services\Curriculum\Access\Roles::CHAIR);
        foreach (app(\App\Services\Curriculum\Reference\ProgramManifest::class)->reference()['programs'] as $program) {
            \App\Models\Curriculum\ProgramAssignment::create(['user_id' => $user->id, 'program_key' => $program['id']]);
        }
        $this->actingAs($user);
        config(['database.default' => $default]);
        // Needs the role fixture: the manifest also reads approved program requests.
        $this->mapProgramsToFictionalTestIds();
    }

    /** The record a save stored in the database (open proposal, or publication once approved). */
    protected function savedRecord(string $id): array
    {
        $saved = \App\Models\Cais\CurriculumPublication::where('record_id', $id)->first()
            ?? \App\Models\Cais\CurriculumProposal::where('record_id', $id)->firstOrFail();

        return $saved->record();
    }

    /**
     * Strict record comparison that ignores only the order of top-level keys: record() adds the
     * column-stored fields (status, version, series, program) after the JSON fields (cleanup Step 7).
     */
    protected function assertSameRecord(array $expected, array $actual): void
    {
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }

    /** Overwrite a saved record in the database, e.g. to simulate an older record shape. */
    protected function replaceSavedRecord(string $id, array $record): void
    {
        $saved = \App\Models\Cais\CurriculumPublication::where('record_id', $id)->first()
            ?? \App\Models\Cais\CurriculumProposal::where('record_id', $id)->firstOrFail();
        $saved->forceFill(['source_record' => $record])->save();
    }

    /** Change fields of a saved record, e.g. to simulate an approved or removed state. */
    protected function changeSavedRecord(string $id, array $changes): void
    {
        $this->replaceSavedRecord($id, [...$this->savedRecord($id), ...$changes]);
    }

    /**
     * Point every real connection at a file that does not exist, so a test that
     * forgets to use a fixture connection fails loudly instead of touching MySQL
     * or the developer's local curriculum-access.sqlite file.
     */
    private function blockRealDatabases(): void
    {
        $blocked = ['driver' => 'sqlite', 'database' => storage_path('framework/testing/real-database-blocked-in-tests.sqlite'), 'prefix' => ''];
        foreach (['mysql', 'cais', 'cais_migrations', 'curriculum_access'] as $name) {
            config(['database.connections.'.$name => $blocked]);
            DB::purge($name);
        }
    }

    /** Empty CAIS tables shared by all tests; individual tests insert their own rows. */
    private function createCaisTables(): void
    {
        $default = config('database.default');
        config([
            'database.connections.'.self::CAIS_CONNECTION => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'database.default' => self::CAIS_CONNECTION,
            'curriculum.connection' => self::CAIS_CONNECTION,
        ]);
        DB::purge(self::CAIS_CONNECTION);
        Schema::create('tbl_course', function (Blueprint $table) {
            $table->bigInteger('course_id')->primary();
            $table->integer('college_id')->nullable();
        });
        Schema::create('tbl_major', function (Blueprint $table) {
            $table->bigInteger('major_id')->primary();
            $table->bigInteger('course_id');
        });
        Schema::create('tbl_curriculum', function (Blueprint $table) {
            $table->increments('id');
            $table->string('code');
            $table->date('approved_date')->nullable();
            $table->timestamps();
        });
        Schema::create('tbl_subjects', function (Blueprint $table) {
            $table->increments('id');
            foreach (['curriculum_id', 'course_id', 'college_id', 'units', 'year', 'semester'] as $name) {
                $table->integer($name)->nullable();
            }
            $table->string('code');
            $table->text('description')->nullable();
            $table->string('pre_req_subject')->nullable();
            $table->string('sched_id')->nullable();
            $table->timestamps();
        });
        Schema::create('curriculum_versions', function (Blueprint $table) {
            $table->id();
            $table->integer('curriculum_id');
            $table->bigInteger('course_id');
            $table->string('effective_year', 32)->nullable();
            $table->integer('version_number');
            $table->integer('status')->default(0);
            $table->timestamps();
            $table->unique(['course_id', 'effective_year', 'version_number'], 'cv_course_year_version_unique');
        });
        Schema::create('tbl_class_schedule', function (Blueprint $table) {
            $table->string('schedid')->primary();
            $table->integer('subject_code');
        });
        (require database_path('migrations/cais/2026_10_19_000001_add_curriculum_publications.php'))->up();
        // SQLite cannot run the withdrawal migration's ->change(); add its new column directly.
        Schema::table('curriculum_publications', fn (Blueprint $table) => $table->timestamp('removed_at')->nullable());
        (require database_path('migrations/cais/2026_10_21_000004_create_curriculum_proposals.php'))->up();
        (require database_path('migrations/cais/2026_11_16_000001_add_filter_columns_to_curriculum_records.php'))->up();
        (require database_path('migrations/cais/2026_11_17_000001_remove_column_fields_from_source_record.php'))->up();
        (require database_path('migrations/cais/2026_11_17_000002_create_curriculum_oad_details.php'))->up();
        (require database_path('migrations/cais/2026_11_18_000001_create_curriculum_change_log.php'))->up();
        (require database_path('migrations/cais/2026_11_18_000002_create_curriculum_semester_comments.php'))->up();
        // 2026_11_24_000001 (record_hash to varchar(200)) is skipped: SQLite cannot ->change() and ignores varchar length.
        (require database_path('migrations/cais/2026_11_24_000002_let_oad_details_belong_to_proposals.php'))->up();
        (require database_path('migrations/cais/2026_12_06_000001_add_major_to_curriculum_versions.php'))->up();
        config(['database.default' => $default]);
    }

    /**
     * FICTIONAL test-only CAIS IDs: one tbl_course row per base program (from 1001) and one
     * tbl_major row per major/track (from 5001). They exist only in the in-memory test database
     * so saves can be staged as proposals; they are not real CAIS mappings.
     * Tests about missing mappings override curriculum_publication.programs themselves.
     */
    private function mapProgramsToFictionalTestIds(): void
    {
        $db = DB::connection(self::CAIS_CONNECTION);
        $courses = [];
        $mappings = [];
        $nextMajor = 5001;
        foreach (app(\App\Services\Curriculum\Reference\ProgramManifest::class)->reference()['programs'] as $program) {
            $courseId = $courses[$program['base_program_id']] ??= 1001 + count($courses);
            $majorId = $program['major_name'] === null ? null : $nextMajor++;
            if ($majorId !== null) {
                $db->table('tbl_major')->insert(['major_id' => $majorId, 'course_id' => $courseId]);
            }
            $mappings[$program['id']] = ['course_id' => $courseId, 'major_id' => $majorId];
        }
        $db->table('tbl_course')->insert(array_map(fn ($id) => ['course_id' => $id, 'college_id' => null], array_values($courses)));
        config(['curriculum_publication.programs' => $mappings]);
    }
}
