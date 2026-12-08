<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The Dec 8, 2026 migrations that drop the program request and "Students without a major" tables
 * (docs/superpowers/specs/2026-12-08-remove-program-requests-and-undecided-majors-design.md).
 */
class RemovedFeatureTablesMigrationTest extends TestCase
{
    private const DROP_REQUESTS = 'migrations/2026_12_08_000001_drop_curriculum_program_requests.php';
    private const DROP_UNDECIDED = 'migrations/cais/2026_12_08_000001_drop_curriculum_undecided_majors.php';

    public function test_program_request_tables_are_dropped_and_rollback_restores_them(): void
    {
        // TestCase's fresh in-memory module database: it has users (with curriculum_department_key, which the
        // Nov 23 migration reads) and none of the program request tables.
        foreach ([
            'migrations/2026_10_21_000005_create_curriculum_program_requests.php',
            'migrations/2026_10_21_000006_create_curriculum_program_majors.php',
            'migrations/2026_10_22_000001_add_program_checklist_structure.php',
            'migrations/2026_11_23_000001_add_department_to_program_requests.php',
        ] as $old) {
            $this->migrate('role_fixture', $old, 'up');
        }
        $schema = DB::connection('role_fixture')->getSchemaBuilder();

        $this->migrate('role_fixture', self::DROP_REQUESTS, 'up');
        $this->assertFalse($schema->hasTable('curriculum_program_requests'));
        $this->assertFalse($schema->hasTable('curriculum_program_majors'));

        $this->migrate('role_fixture', self::DROP_REQUESTS, 'down');
        $this->assertTrue($schema->hasColumns('curriculum_program_requests', ['id', 'user_id', 'college_key', 'name',
            'major_name', 'identity_hash', 'status', 'edit_count', 'returned_edit_count', 'remarks', 'history', 'course_id',
            'major_id', 'mapping_database', 'checklist_structure', 'department_key', 'created_at', 'updated_at']));
        $this->assertTrue($schema->hasColumns('curriculum_program_majors', ['id', 'program_request_id', 'entry_key', 'name',
            'name_key', 'position', 'major_id', 'created_at', 'updated_at', 'deleted_at']));
        $this->assertSame(0, DB::connection('role_fixture')->table('curriculum_program_requests')->count());
    }

    public function test_dropping_program_request_tables_that_never_existed_is_fine(): void
    {
        $schema = DB::connection('role_fixture')->getSchemaBuilder();
        $this->assertFalse($schema->hasTable('curriculum_program_requests'));

        $this->migrate('role_fixture', self::DROP_REQUESTS, 'up');

        $this->assertFalse($schema->hasTable('curriculum_program_requests'));
        $this->assertFalse($schema->hasTable('curriculum_program_majors'));
    }

    public function test_undecided_majors_table_is_dropped_and_rollback_restores_it(): void
    {
        // TestCase already ran the drop after the Dec 6 migration, like the real CAIS database.
        $this->assertFalse($this->cais()->hasTable('curriculum_undecided_majors'));

        $this->migrate(config('curriculum.connection'), self::DROP_UNDECIDED, 'down');
        $this->assertTrue($this->cais()->hasColumns(
            'curriculum_undecided_majors',
            ['id', 'course_id', 'major_id', 'set_by', 'created_at', 'updated_at']
        ));

        $this->migrate(config('curriculum.connection'), self::DROP_UNDECIDED, 'up');
        $this->assertFalse($this->cais()->hasTable('curriculum_undecided_majors'));
    }

    private function cais(): Builder
    {
        return DB::connection(config('curriculum.connection'))->getSchemaBuilder();
    }

    /** Runs one migration on the given connection (migrations use the default connection). */
    private function migrate(string $connection, string $file, string $method): void
    {
        $default = config('database.default');
        config(['database.default' => $connection]);
        try {
            (require database_path($file))->{$method}();
        } finally {
            config(['database.default' => $default]);
        }
    }
}
