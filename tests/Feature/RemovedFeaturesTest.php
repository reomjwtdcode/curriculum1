<?php

namespace Tests\Feature;

use App\Models\Cais\CurriculumPublication;
use App\Models\Curriculum\ProgramAssignment;
use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Catalog\EffectiveCurricula;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Program requests and "Students without a major" were removed on Dec 8, 2026
 * (docs/superpowers/specs/2026-12-08-remove-program-requests-and-undecided-majors-design.md).
 */
class RemovedFeaturesTest extends TestCase
{
    private const OLD_REQUESTED_PROGRAM = 'program-00000000-0000-0000-0000-000000000001';

    public function test_program_request_routes_are_gone(): void
    {
        foreach ([
            'curricula.programs', 'curricula.programs.show', 'curricula.programs.review', 'curricula.programs.department',
            'curricula.programs.create', 'curricula.programs.store', 'curricula.programs.update',
        ] as $name) {
            $this->assertFalse(Route::has($name), $name);
        }
        $this->actingAs($this->user(Roles::SUPER_ADMIN))->get('/curricula/programs')->assertNotFound();
    }

    public function test_the_menu_has_no_program_requests(): void
    {
        $this->actingAs($this->user(Roles::SUPER_ADMIN))->get(route('curricula.access'))
            ->assertOk()->assertDontSee('Program requests');
        $this->actingAs($this->user(Roles::CHAIR))->get(route('curricula.approval-status'))
            ->assertOk()->assertDontSee('Program requests');
    }

    public function test_a_leftover_requested_program_assignment_is_not_offered_and_breaks_nothing(): void
    {
        // A chair without a department: access comes from their assignment rows.
        $chair = $this->user(Roles::CHAIR);
        ProgramAssignment::create(['user_id' => $chair->id, 'program_key' => self::OLD_REQUESTED_PROGRAM]);

        $this->assertNotContains(self::OLD_REQUESTED_PROGRAM, app(AccessScope::class)->programKeys($chair));
        $this->actingAs($chair)->get(route('curricula.approval-status'))->assertOk();
        $this->actingAs($chair)->get(route('curricula.drafts'))->assertOk();
    }

    public function test_a_curriculum_saved_under_a_requested_program_still_shows_in_the_catalog(): void
    {
        $id = 'manual-'.hash('sha256', self::OLD_REQUESTED_PROGRAM);
        $curriculumId = DB::connection(config('curriculum.connection'))->table('tbl_curriculum')->insertGetId(['code' => $id]);
        CurriculumPublication::create([
            'record_id' => $id, 'record_hash' => str_repeat('0', 64), 'curriculum_id' => $curriculumId,
            'course_id' => 1001, 'subject_ids' => [],
            'source_record' => ['id' => $id, 'program_id' => self::OLD_REQUESTED_PROGRAM, 'college_id' => 'engineering',
                // The catalog lists a curriculum only through its subject lines, so it needs one.
                'label' => 'Removed Request Curriculum', 'approval_status' => 'draft', 'version' => 1,
                'subjects' => [['code' => 'DS 1100', 'title' => 'Data Science Basics', 'units' => '3',
                    'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => '-', 'year_level' => 1,
                    'semester' => 1, 'entry_type' => 'Checklist course', 'elective_group' => '', 'source_page' => null]],
                'effective_year' => '2024-2025', 'source' => ['kind' => 'manual', 'reference' => ''],
                'review_notes' => [], 'semester_totals' => []],
        ]);

        $this->actingAs($this->user(Roles::SUPER_ADMIN))->get('/?scope=all')
            ->assertOk()->assertSee('Removed Request Curriculum')->assertSee('Unassigned program');
    }

    public function test_students_without_a_major_is_gone(): void
    {
        $this->assertFalse(Route::has('curricula.undecided-majors'));
        $this->assertFalse(Route::has('curricula.undecided-majors.update'));
        $this->assertFalse(method_exists(EffectiveCurricula::class, 'forStudent'));
        $admin = $this->user(Roles::SUPER_ADMIN);
        $this->actingAs($admin)->get('/curricula/undecided-majors')->assertNotFound();
        // The menu label and the Super Admin's role description on the access page.
        $this->actingAs($admin)->get(route('curricula.access'))->assertOk()
            ->assertDontSee('Students without a major')->assertDontSee('students without a major');
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}
