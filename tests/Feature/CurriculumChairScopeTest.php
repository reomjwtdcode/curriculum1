<?php

namespace Tests\Feature;

use App\Data\Curriculum\CurriculumRecord;
use App\Models\Curriculum\RequestedProgram;
use App\Models\User;
use App\Services\Curriculum\Access\AccessManager;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Import\ImportStore;
use App\Services\Curriculum\Reference\ProgramManifest;
use App\Services\Curriculum\Reference\ProgramRequestService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Cleanup Step 4: one rule decides which programs a department chair can see. */
class CurriculumChairScopeTest extends TestCase
{
    private const DEPARTMENT = 'agriculture:animal-science';

    // FICTIONAL test-only program, added to an in-memory copy of the inventory (the real file is untouched).
    private const NEW_PROGRAM = 'bachelor-of-science-in-scope-test-animal-production';

    private User $admin;

    private User $chair;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = $this->user(Roles::ADMIN);
        $this->chair = $this->user(Roles::CHAIR);
        // Assigned by department, before the new program exists.
        app(AccessManager::class)->assignDepartment($this->admin, $this->chair, Roles::CHAIR, 'agriculture', self::DEPARTMENT);
    }

    public function test_a_program_added_to_the_department_later_shows_on_the_catalog_and_approval_status(): void
    {
        $this->addProgramToDepartment();
        $this->assertNotContains(
            self::NEW_PROGRAM,
            $this->chair->curriculumPrograms()->pluck('program_key')->all(),
            'The saved assignment snapshot predates the new program.'
        );
        config(['curriculum_publication.programs.'.self::NEW_PROGRAM => ['course_id' => 1001, 'major_id' => null]]);

        $id = app(ImportStore::class)->saveManual((string) Str::uuid(), 'owner', [
            'program' => self::NEW_PROGRAM, 'title' => 'Scope test curriculum',
        ], [[
            'code' => 'ANSC 1100', 'title' => 'Animal production', 'units' => '3', 'lecture_units' => '3', 'laboratory_units' => '0',
            'prerequisites' => '-', 'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
            'elective_group' => '', 'source_page' => null,
        ]], actor: $this->chair);
        $this->changeSavedRecord($id, ['approval_status' => 'submitted']);

        $this->actingAs($this->chair);
        $this->get('/?curriculum='.$id)->assertOk()->assertSee('Scope test curriculum');
        $this->get('/curricula/approval-status?status=')->assertOk()->assertSee($id);
        $this->get('/curricula/approval-status?status=submitted')->assertOk()->assertSee($id);
        $this->assertContains(self::NEW_PROGRAM, app(AccessScope::class)->programKeys($this->chair));
    }

    public function test_department_chair_sees_their_own_program_request_but_not_its_curricula_yet(): void
    {
        $requestedProgram = RequestedProgram::create([
            'id' => (string) Str::uuid(), 'user_id' => $this->chair->id, 'college_key' => 'agriculture',
            'name' => 'Bachelor of Science in Scope Test Requested Program', 'identity_hash' => hash('sha256', 'scope-test-request'),
            'status' => 'approved', 'edit_count' => 1, 'history' => [], 'course_id' => 1001, 'mapping_database' => ':memory:',
        ]);
        $this->actingAs($this->chair);
        $scope = app(AccessScope::class);
        $requests = app(ProgramRequestService::class);

        // The chair can still open the program request they created (scope = their department's college).
        $this->assertSame(['agriculture'], $requests->colleges($this->chair));
        $this->assertTrue($requests->canView($this->chair, $requestedProgram));
        $this->get('/curricula/programs/'.$requestedProgram->id)->assertOk();

        // Today's behavior, recorded on purpose: requested programs belong to a college, not a department,
        // so a department chair cannot see or create curricula for the approved program. This is an open
        // question for the project lead (MD/27_Cleanup_Plan.md, Step 4); change this when it is decided.
        $this->assertFalse($scope->assigned($this->chair, $requestedProgram->programKey()));
        $this->assertFalse($scope->canCreate($this->chair, $requestedProgram->programKey()));
        // Whatever the answer, the catalog rule and the Approval Status list must agree.
        $this->assertNotContains($requestedProgram->programKey(), $scope->programKeys($this->chair));
    }

    public function test_list_checkers_give_the_same_answers_as_the_single_record_checks(): void
    {
        $listChair = auth()->user(); // Tests\TestCase chair: explicit program list, no department.
        $listChair->curriculumPrograms()->where('program_key', 'bachelor-of-science-in-agriculture')->delete();
        $users = [$this->chair, $listChair, $this->user(Roles::OLOI), $this->admin, null];
        $programs = collect(app(ProgramManifest::class)->reference()['programs'])->pluck('id')->take(12)->all();
        $records = [];
        foreach ($programs as $index => $program) {
            foreach (['draft', 'submitted', 'returned', 'approved'] as $status) {
                $records[] = ['id' => 'r'.$index.$status, 'program_id' => $program, 'approval_status' => $status];
            }
            $records[] = ['id' => 'p'.$index, 'program_id' => $program, 'approval_status' => 'draft',
                'is_proposal' => true, 'proposal_owner_id' => (string) ($index % 2 ? $this->chair->id : $listChair->id)];
            $records[] = ['id' => 'x'.$index, 'program_id' => $program, 'approval_status' => 'approved', 'removed_at' => '2026-11-01'];
        }
        $scope = app(AccessScope::class);
        foreach ($users as $user) {
            $view = $scope->viewChecker($user);
            $compare = $scope->compareChecker($user);
            foreach ($records as $record) {
                $dto = CurriculumRecord::fromArray($record);
                $this->assertSame($scope->canView($user, $record), $view($record), 'canView '.$record['id']);
                $this->assertSame($scope->canCompare($user, $record), $compare($record), 'canCompare '.$record['id']);
                // Step 8 item 3: the CurriculumRecord DTO gives the same answers as the array.
                foreach (['canView', 'canCompare', 'canDownload', 'canEdit'] as $method) {
                    $this->assertSame($scope->{$method}($user, $record), $scope->{$method}($user, $dto), $method.' DTO '.$record['id']);
                }
                if ($user !== null) {
                    $this->assertSame($scope->canSubmit($user, $record), $scope->canSubmit($user, $dto), 'canSubmit DTO '.$record['id']);
                }
                $this->assertSame($view($record), $view($dto), 'viewChecker DTO '.$record['id']);
                $this->assertSame($compare($record), $compare($dto), 'compareChecker DTO '.$record['id']);
            }
        }
    }

    private function addProgramToDepartment(): void
    {
        $path = database_path('imports/clsu-programs.json');
        $manifest = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        foreach ($manifest['colleges'] as &$college) {
            if ($college['key'] === 'agriculture') {
                $college['programs'][] = ['key' => self::NEW_PROGRAM, 'name' => 'Bachelor of Science in Scope Test Animal Production'];
                $college['program_departments'][] = ['program_key' => self::NEW_PROGRAM, 'department_key' => 'animal-science', 'role' => 'primary'];
            }
        }
        unset($college);
        File::partialMock()->shouldReceive('get')->with($path)->andReturn(json_encode($manifest));
        $this->app->forgetInstance(ProgramManifest::class); // Re-read the (changed) inventory.
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}
