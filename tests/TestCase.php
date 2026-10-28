<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        // Existing feature tests exercise content as an authenticated, assigned chair.
        // Authorization tests explicitly replace this identity or sign out.
        $default = config('database.default');
        config([
            'database.connections.role_fixture' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'database.default' => 'role_fixture',
            'curriculum_access.connection' => 'role_fixture',
            'curriculum_access.local_preview' => false,
        ]);
        \Illuminate\Support\Facades\DB::purge('role_fixture');
        foreach ([
            '2014_10_12_000000_create_users_table.php',
            '2026_10_28_000001_add_curriculum_department_to_users.php',
            '2026_10_21_000001_create_permission_tables.php',
            '2026_10_21_000002_create_curriculum_program_assignments.php',
            '2026_10_21_000003_create_curriculum_working_drafts.php',
            '2026_10_21_000005_create_curriculum_program_requests.php',
            '2026_10_21_000006_create_curriculum_program_majors.php',
            '2026_10_22_000001_add_program_checklist_structure.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $this->seed(\Database\Seeders\CurriculumRoleSeeder::class);
        $user = \App\Models\User::create(['name' => 'Test chair', 'email' => 'chair@example.test', 'password' => 'unused-test-password']);
        $user->assignRole(\App\Services\Curriculum\Access\CurriculumRoles::CHAIR);
        foreach (app(\App\Services\Curriculum\Reference\ProgramManifest::class)->reference()['programs'] as $program) {
            \App\Models\CurriculumProgramAssignment::create(['user_id' => $user->id, 'program_key' => $program['id']]);
        }
        $this->actingAs($user);
        config(['database.default' => $default]);
    }
}
