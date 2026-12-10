<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Curriculum\Access\AccessManager;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Access\Roles;
use Database\Seeders\CurriculumRoleSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CurriculumAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Auth::logout();
        config([
            'database.connections.access_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'database.default' => 'access_test', 'curriculum_access.connection' => 'access_test',
        ]);
        DB::purge('access_test');
        foreach ([
            '2014_10_12_000000_create_users_table.php',
            '2026_10_28_000001_add_curriculum_department_to_users.php',
            '2026_11_25_000002_add_login_fields_to_users.php',
            '2026_10_21_000001_create_permission_tables.php',
            '2026_10_21_000002_create_curriculum_program_assignments.php',
            '2026_10_21_000003_create_curriculum_working_drafts.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $this->seed(CurriculumRoleSeeder::class);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_role_matrix_and_program_scoping_are_enforced(): void
    {
        $access = app(AccessScope::class);
        $admin = $this->user(Roles::OAD_ADMIN);
        $chair = $this->user(Roles::CHAIR);
        $oloi = $this->user(Roles::OLOI_APPROVER);
        $program = 'bachelor-of-science-in-agriculture';
        $draft = ['program_id' => $program, 'approval_status' => 'draft'];
        $approved = [...$draft, 'approval_status' => 'approved'];
        $this->assertFalse($access->canEdit($admin, $approved));
        // Dec 10, 2026: the OAD Admin sees only curricula OLOI approved (StatusVisibilityTest has every role).
        foreach (['draft' => false, 'submitted' => false, 'returned' => false, 'awaiting_ched' => true, 'approved' => true] as $status => $visible) {
            $record = [...$draft, 'approval_status' => $status];
            $this->assertSame($visible, $access->canView($admin, $record), $status);
            $this->assertFalse($access->canEdit($admin, $record));
        }
        // Nov 25: versions and deletion moved from the OAD Admin to the Super Admin (MD/31).
        $superAdmin = $this->user(Roles::SUPER_ADMIN);
        $this->assertFalse($admin->can('curricula.manage-version'));
        $this->assertFalse($admin->can('curricula.remove'));
        $this->assertTrue($superAdmin->can('curricula.manage-version'));
        $this->assertTrue($superAdmin->can('curricula.remove'));
        $this->assertFalse($access->canCreate($superAdmin, $program));
        $this->assertFalse($admin->can('import-curricula'));
        $this->assertFalse($admin->can('manage-curriculum-drafts'));
        $this->assertFalse($access->canCreate($admin, $program));
        // OLOI sees everything but drafts (Dec 10, 2026).
        $this->assertFalse($access->canView($oloi, $draft));
        $this->assertTrue($access->canView($oloi, [...$draft, 'approval_status' => 'returned']));
        $this->assertFalse($access->canEdit($oloi, $draft));
        $this->assertFalse($access->canCreate($chair, $program));
        app(AccessManager::class)->assign($superAdmin, $chair, Roles::CHAIR, [$program]);
        $this->assertTrue($access->canCreate($chair, $program));
        $this->assertTrue($access->canEdit($chair, $draft));
        $this->assertFalse($access->canEdit($chair, [...$draft, 'approval_status' => 'submitted']));
        $this->assertTrue($access->canEdit($chair, [...$draft, 'approval_status' => 'returned']));
        $this->assertFalse($access->canEdit($chair, $approved));
        $this->assertFalse($access->canView($chair, ['program_id' => 'unassigned', 'approval_status' => 'approved']));
        $this->assertFalse($access->canView(null, $approved));
    }

    public function test_guests_and_non_creators_cannot_use_entry_endpoints(): void
    {
        $this->getJson('/')->assertUnauthorized();
        $this->actingAs($this->user(Roles::OLOI_APPROVER))->get('/curricula/create')->assertForbidden();
        $this->actingAs($this->user(Roles::OAD_ADMIN))->postJson('/curricula/manual', [])->assertForbidden();
        $this->actingAs($this->user(Roles::CHAIR))->get('/curricula/access')->assertForbidden();
        $this->get('/curricula/approvals')->assertForbidden();
        $this->actingAs($this->user(Roles::OAD_ADMIN))->get('/curricula/approvals')->assertForbidden();
        $this->get('/curricula/approval-status')->assertForbidden();
    }

    public function test_the_role_switcher_is_gone(): void
    {
        // Removed on Dec 9, 2026 (MD/32), also on a developer's computer.
        $this->app->instance('env', 'local');
        $this->get('/local/roles')->assertNotFound();
        $this->post('/local/roles', ['role' => 'admin'])->assertNotFound();
    }

    public function test_unfinished_drafts_allow_missing_subject_values_but_enforce_ownership(): void
    {
        $admin = $this->user(Roles::SUPER_ADMIN);
        $chair = $this->user(Roles::CHAIR);
        $other = $this->user(Roles::CHAIR);
        $program = 'bachelor-of-science-in-agriculture';
        foreach ([$chair, $other] as $person) {
            app(AccessManager::class)->assign($admin, $person, Roles::CHAIR, [$program]);
        }
        $payload = ['program' => $program, 'major' => null, 'title' => '', 'rows' => [['code' => '', 'title' => '']]];
        $this->actingAs($chair)->postJson('/curricula/drafts', $payload)->assertUnprocessable()->assertJsonValidationErrors(['rows.0.lecture_units', 'rows.0.laboratory_units', 'rows.0.units']);
        $payload['rows'][0] += ['lecture_units' => 0, 'laboratory_units' => 0, 'units' => 0];
        $response = $this->postJson('/curricula/drafts', $payload)->assertOk();
        $id = $response->json('data.id');
        $this->get('/curricula/drafts/'.$id.'/edit')->assertOk()->assertSee('data-working-draft', false);
        $this->actingAs($other)->postJson('/curricula/drafts', [...$payload, 'id' => $id])->assertNotFound();
        $this->actingAs($admin)->get('/curricula/drafts/'.$id.'/edit')->assertForbidden();
    }

    public function test_admin_access_page_renders_and_chair_cannot_assign_roles(): void
    {
        $admin = $this->user(Roles::SUPER_ADMIN);
        $chair = $this->user(Roles::CHAIR);
        $this->actingAs($admin)->get('/curricula/access')->assertOk()->assertSee('Curriculum access');
        $this->actingAs($chair)->put('/curricula/access/'.$chair->id, ['role' => Roles::OAD_ADMIN])->assertForbidden();
    }

    public function test_only_the_super_admin_manages_access(): void
    {
        $person = $this->user(Roles::CHAIR);
        $this->actingAs($this->user(Roles::OAD_ADMIN))->get('/curricula/access')->assertForbidden();
        $this->put('/curricula/access/'.$person->id, ['role' => Roles::OLOI_VIEWER])->assertForbidden();
        $this->actingAs($this->user(Roles::SUPER_ADMIN))->get('/curricula/access')->assertOk();
        $this->put('/curricula/access/'.$person->id, ['role' => Roles::OLOI_VIEWER])->assertRedirect();
        $this->assertSame([Roles::OLOI_VIEWER], $person->fresh()->getRoleNames()->all());
    }

    public function test_a_super_admin_cannot_change_their_own_role(): void
    {
        $super = $this->user(Roles::SUPER_ADMIN);
        $this->actingAs($super)->putJson('/curricula/access/'.$super->id, ['role' => Roles::OAD_ADMIN])
            ->assertStatus(422); // The JSON error handler hides abort messages; the role stays.
        $this->put('/curricula/access/'.$super->id, ['role' => Roles::OLOI_VIEWER])->assertStatus(422);
        $this->assertTrue($super->fresh()->hasRole(Roles::SUPER_ADMIN));
    }

    public function test_the_access_page_lists_the_five_roles_with_their_descriptions(): void
    {
        $html = $this->actingAs($this->user(Roles::SUPER_ADMIN))->get('/curricula/access')->assertOk();
        foreach (Roles::DESCRIPTIONS as $role => $description) {
            $html->assertSee('<option value="'.$role.'"', false)
                ->assertSee('data-description="'.e($description).'"', false)
                ->assertSee('<dt class="text-cobra-green font-semibold">'.$role.'</dt>', false);
        }
        $html->assertDontSee('>ADMIN<', false)->assertDontSee('OLOI can view and review');
    }

    public function test_department_assignment_includes_both_roles_and_replaces_previous_access(): void
    {
        $admin = $this->user(Roles::SUPER_ADMIN);
        $chair = $this->user(Roles::CHAIR);
        $url = '/curricula/access/'.$chair->id;
        $this->actingAs($admin)->putJson($url, ['role' => Roles::CHAIR])->assertUnprocessable();
        $this->putJson($url, ['role' => Roles::CHAIR, 'college' => 'unknown'])->assertUnprocessable();
        $this->putJson($url, ['role' => Roles::CHAIR, 'college' => 'agriculture'])->assertUnprocessable();
        $this->putJson($url, ['role' => Roles::CHAIR, 'college' => 'agriculture', 'department' => 'engineering:information-technology'])->assertUnprocessable();
        $this->put($url, ['role' => Roles::CHAIR, 'college' => 'agriculture', 'department' => 'agriculture:agri-management'])
            ->assertRedirect()->assertSessionHas('curriculum-success', 'Role and program access updated.');
        $this->get('/curricula/access')->assertOk()->assertSee('Role and program access updated.');
        $chair->refresh();
        $this->assertSame('agriculture:agri-management', $chair->curriculum_department_key);
        $reference = app(\App\Services\Curriculum\Reference\ProgramManifest::class)->reference();
        $access = app(AccessScope::class);
        foreach ($reference['programs'] as $program) {
            $this->assertSame(in_array('agriculture:agri-management', array_column($program['departments'] ?? [], 'id'), true), $access->canCreate($chair, $program['id']));
        }
        $this->assertTrue($access->canCreate($chair, 'bachelor-of-science-in-agriculture'));
        $this->assertTrue($access->canCreate($chair, 'bachelor-of-science-in-agribusiness'));
        $this->put($url, ['role' => Roles::CHAIR, 'college' => 'home-science-industry', 'department' => 'home-science-industry:textile-and-garment-technology'])->assertRedirect();
        $chair->refresh();
        foreach ($reference['programs'] as $program) {
            $this->assertSame(in_array('home-science-industry:textile-and-garment-technology', array_column($program['departments'] ?? [], 'id'), true), $access->canCreate($chair, $program['id']));
        }
        $this->assertCount(3, $chair->curriculumPrograms);
        // An existing program outside the chair's department is refused by the service (403), not hidden by validation.
        $this->actingAs($chair)->postJson('/curricula/drafts', ['program' => 'bachelor-of-science-in-food-technology', 'major' => '', 'rows' => []])
            ->assertForbidden();
        $this->actingAs($admin)->putJson($url, ['role' => Roles::CHAIR, 'college' => 'engineering', 'department' => 'engineering:engineering-science'])->assertUnprocessable();
        $this->put($url, ['role' => Roles::CHAIR, 'college' => 'science', 'department' => 'science:ctmrd'])->assertRedirect();
        $this->assertSame(0, $chair->curriculumPrograms()->count());
        $this->put($url, ['role' => Roles::OAD_ADMIN])->assertRedirect();
        $this->assertNull($chair->fresh()->curriculum_department_key);
        $this->assertSame(0, $chair->curriculumPrograms()->count());
    }

    public function test_approval_is_a_locked_state_transition_and_ched_approval_makes_the_curriculum_usable(): void
    {
        config(['curriculum.connection' => 'access_test']);
        \Illuminate\Support\Facades\Schema::create('tbl_course', function ($table) {
            $table->bigInteger('course_id')->primary();
        });
        \Illuminate\Support\Facades\Schema::create('tbl_curriculum', function ($table) {
            $table->id();
            $table->date('approved_date')->nullable();
            $table->timestamps();
        });
        \Illuminate\Support\Facades\Schema::create('curriculum_versions', function ($table) {
            $table->id();
            $table->integer('curriculum_id');
            $table->bigInteger('major_id')->nullable();
            $table->integer('status')->default(0);
            $table->timestamps();
        });
        $usable = fn (int $curriculumId) => (int) DB::table('curriculum_versions')->where('curriculum_id', $curriculumId)->value('status');
        \Illuminate\Support\Facades\Schema::create('curriculum_publications', function ($table) {
            $table->id();
            $table->string('record_id')->unique();
            $table->integer('curriculum_id');
            $table->bigInteger('course_id'); // Required in the real table; the approval list groups by it.
            $table->json('source_record');
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
        });
        (require database_path('migrations/cais/2026_10_21_000004_create_curriculum_proposals.php'))->up();
        (require database_path('migrations/cais/2026_11_16_000001_add_filter_columns_to_curriculum_records.php'))->up();
        (require database_path('migrations/cais/2026_11_18_000001_create_curriculum_change_log.php'))->up();
        (require database_path('migrations/cais/2026_11_18_000002_create_curriculum_semester_comments.php'))->up();
        // The final approval saves the date CHED noted the contents with the OAD details.
        (require database_path('migrations/cais/2026_11_17_000002_create_curriculum_oad_details.php'))->up();
        (require database_path('migrations/cais/2026_11_24_000002_let_oad_details_belong_to_proposals.php'))->up();
        $admin = $this->user(Roles::SUPER_ADMIN);
        $chair = $this->user(Roles::CHAIR);
        $oloi = $this->user(Roles::OLOI_APPROVER);
        $program = 'bachelor-of-science-in-agriculture';
        app(AccessManager::class)->assign($admin, $chair, Roles::CHAIR, [$program]);
        $curriculum = \App\Models\Cais\Curriculum::create([]);
        DB::table('curriculum_versions')->insert(['curriculum_id' => $curriculum->id]);
        $id = 'manual-'.hash('sha256', 'approval');
        $peoId = '11111111-1111-4111-8111-111111111111';
        \Illuminate\Support\Facades\DB::table('tbl_course')->insert(['course_id' => 10]);
        $publication = \App\Models\Cais\CurriculumPublication::create([
            'record_id' => $id, 'curriculum_id' => $curriculum->id, 'course_id' => 10,
            'source_record' => ['program_id' => $program, 'program_outcomes' => [
                'all_programs' => [['code' => 'a', 'description' => 'Communicate effectively.', 'statement' => 'Communicate.', 'peo_ids' => [$peoId]]],
                'ite_disciplines' => [['code' => 'a', 'description' => 'Analyze computing problems.', 'statement' => 'Analyze problems.', 'peo_ids' => [$peoId]]],
                'program_specific' => [['code' => 'a', 'description' => 'Apply discipline knowledge.', 'statement' => 'Apply knowledge.', 'peo_ids' => [$peoId]]],
            ], 'program_objectives' => ['items' => [['id' => $peoId, 'description' => 'Professional competence.']]]],
        ]);
        $url = '/curricula/'.$id.'/approval';
        // OLOI cannot open a draft at all (Dec 10, 2026), so approving one is refused before any status check.
        $this->actingAs($oloi)->postJson($url, ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20'])->assertForbidden();
        $this->get('/curricula/approvals')->assertOk()->assertSee('No curricula awaiting approval');
        $beforeSubmit = $publication->fresh()->record();
        $this->actingAs($chair)->postJson($url, ['action' => 'submit'])
            ->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->assertSame($beforeSubmit, $publication->fresh()->record());
        $this->actingAs($chair)->post($url, ['confirmed' => true, 'action' => 'submit'])->assertRedirect();
        $this->get('/curricula/approval-status')->assertOk()->assertSee('Awaiting OLOI approval')->assertSee($id);
        $this->postJson($url, ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20'])->assertForbidden();
        $this->actingAs($oloi)->postJson($url, ['confirmed' => true, 'action' => 'return-draft'])->assertUnprocessable();
        $beforeDecision = $publication->fresh()->record();
        foreach (['approve-oloi', 'approve', 'return-draft', 'return-ched'] as $action) {
            $this->postJson($url, ['action' => $action, 'remarks' => 'Review notes'])
                ->assertUnprocessable()->assertJsonValidationErrors('confirmed');
            $this->postJson($url, ['action' => $action, 'remarks' => 'Review notes', 'confirmed' => false])
                ->assertUnprocessable()->assertJsonValidationErrors('confirmed');
            $this->assertSame($beforeDecision, $publication->fresh()->record());
        }
        $this->get('/curricula/approvals')->assertOk()->assertSee('Review curriculum')->assertSee($id);
        $this->post($url, ['confirmed' => true, 'action' => 'return-draft', 'remarks' => 'Check the units.'])->assertRedirect();
        $this->assertSame('returned', $publication->fresh()->record()['approval_status']);
        $this->postJson($url, ['confirmed' => true, 'action' => 'return-draft', 'remarks' => 'Repeated click.'])->assertUnprocessable();
        $this->assertCount(2, $publication->fresh()->record()['approval_history']);
        $this->get('/curricula/approvals')->assertOk()->assertSee('No curricula awaiting approval');
        $this->actingAs($chair)->postJson($url, ['confirmed' => true, 'action' => 'submit'])->assertUnprocessable()->assertJsonValidationErrors('approval');
        $this->assertSame('returned', $publication->fresh()->record()['approval_status']);
        $this->actingAs($oloi)->postJson($url, ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20'])->assertUnprocessable();
        // A saved corrected version starts a new draft; the returned snapshot stays intact.
        $parent = $publication->fresh();
        $parentId = $id;
        $id = 'manual-'.hash('sha256', 'saved-corrections');
        $curriculum = \App\Models\Cais\Curriculum::create([]);
        DB::table('curriculum_versions')->insert(['curriculum_id' => $curriculum->id]);
        $record = $parent->record();
        $record['approval_status'] = 'draft';
        $record['revision_of'] = $parentId;
        $record['version'] = 2;
        unset($record['approval_history'], $record['approval_remarks']);
        $publication = \App\Models\Cais\CurriculumPublication::create([
            'record_id' => $id, 'curriculum_id' => $curriculum->id, 'course_id' => 10, 'source_record' => $record,
        ]);
        $url = '/curricula/'.$id.'/approval';
        // A draft revision: OLOI cannot open it (Dec 10, 2026), so approving it is refused.
        $this->actingAs($oloi)->postJson($url, ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20'])->assertForbidden();
        $this->actingAs($chair)->post($url, ['confirmed' => true, 'action' => 'submit'])->assertRedirect();
        $this->get('/curricula/approval-status')->assertOk()->assertSee('Check the units.');
        $this->actingAs($oloi)->get('/curricula/approvals')->assertOk()->assertSee('Check the units.');
        $this->actingAs($oloi)->post($url, ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20', 'remarks' => 'Corrections checked. Approved.'])->assertRedirect();
        $this->assertSame('approved', $publication->fresh()->record()['approval_status']);
        $this->assertCount(2, $publication->fresh()->record()['approval_history']);
        $this->assertSame('returned', $parent->fresh()->record()['approval_status']);
        $this->assertSame('Corrections checked. Approved.', $publication->fresh()->record()['approval_remarks']);
        $this->assertNotNull($curriculum->fresh()->approved_date);
        // Approved by OLOI and CHED = usable in CAIS; the returned version is not.
        $this->assertSame(1, $usable($curriculum->id));
        $this->assertSame(0, $usable($parent->curriculum_id));
        $this->get('/curricula/approvals')->assertOk()->assertSee('No curricula awaiting approval');
        $this->postJson($url, ['confirmed' => true, 'action' => 'return-ched', 'remarks' => 'Too late'])->assertUnprocessable();
        $this->actingAs($chair)->get('/curricula/approval-status')->assertOk()
            ->assertSee('Approved')->assertSee('Check the units.')->assertSee('Corrections checked. Approved.')->assertSee($id);
        $this->get('/curricula/approval-status?status=returned&sort=created_desc')->assertOk()->assertDontSee($id);
        $this->get('/curricula/approval-status?status=approved&sort=edited_asc')->assertOk()->assertSee($id);
        $this->getJson('/curricula/approval-status?sort=unknown')->assertUnprocessable();
        $this->actingAs($oloi)->get('/curricula/approvals?status=approved&sort=name_asc')->assertOk()->assertSee($id);
        $this->get('/curricula/approvals?status=&sort=created_asc')->assertOk()->assertSee($id);
        // OLOI does not see drafts (Dec 10, 2026), so Draft is not a status it may filter by.
        $this->getJson('/curricula/approvals?status=draft')->assertUnprocessable()->assertJsonValidationErrors('status');
        $other = $this->user(Roles::CHAIR);
        $this->actingAs($other)->get('/curricula/approval-status')->assertOk()->assertDontSee($id);
        $this->get('/curricula/approval-status?status=approved&sort=edited_desc')->assertOk()->assertDontSee($id);
        DB::table('curriculum_publications')->where('record_id', $id)->update(['removed_at' => now()]);
        $this->actingAs($chair)->get('/curricula/approval-status')->assertOk()->assertDontSee($id);
    }
}
