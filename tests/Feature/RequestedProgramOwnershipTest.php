<?php

namespace Tests\Feature;

use App\Models\Curriculum\ProgramMajor;
use App\Models\Curriculum\RequestedProgram;
use App\Models\User;
use App\Services\Curriculum\Access\AccessManager;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

/** A requested program belongs to the requesting chair's department; Admin can change it (Nov 23, 2026). */
class RequestedProgramOwnershipTest extends TestCase
{
    private const MIGRATION = 'migrations/2026_11_23_000001_add_department_to_program_requests.php';

    private User $admin;

    private int $requests = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Roles::SUPER_ADMIN);
    }

    public function test_migration_fills_the_authors_department_only_within_the_requests_college(): void
    {
        $chair = $this->departmentChair('agriculture:animal-science');
        $listChair = auth()->user(); // Tests\TestCase chair: explicit program list, no department.
        $migration = require database_path(self::MIGRATION);
        $default = config('database.default');
        config(['database.default' => 'role_fixture']);
        try {
            $migration->down();
            $sameCollege = $this->requestedProgram($chair, 'agriculture', null);
            $otherCollege = $this->requestedProgram($chair, 'science', null);
            $noDepartment = $this->requestedProgram($listChair, 'agriculture', null);
            $migration->up();
        } finally {
            config(['database.default' => $default]);
        }

        $this->assertSame('agriculture:animal-science', $sameCollege->fresh()->department_key);
        $this->assertNull($otherCollege->fresh()->department_key);
        $this->assertNull($noDepartment->fresh()->department_key);
    }

    public function test_chairs_of_the_owning_department_get_the_approved_program_and_its_majors(): void
    {
        $chair = $this->departmentChair('agriculture:animal-science');
        $program = $this->requestedProgram($chair, 'agriculture', 'agriculture:animal-science', majors: ['Dairy']);
        // A chair who takes over the department later, and a chair of another department.
        $nextChair = $this->departmentChair('agriculture:animal-science');
        $other = $this->departmentChair('agriculture:crop-science');
        $base = $program->programKey();
        $major = $program->majors->first()->entry_key;
        $scope = app(AccessScope::class);

        $this->assertTrue($scope->assigned($chair, $base));
        $this->assertTrue($scope->assigned($nextChair, $major));
        $this->assertTrue($scope->canCreate($nextChair, $base));
        $this->assertFalse($scope->assigned($other, $base));
        $this->assertContains($base, $scope->programKeys($chair));
        $this->assertNotContains($base, $scope->programKeys($other));
        foreach ([$chair, $other] as $user) {
            $record = ['id' => 'ownership-test', 'program_id' => $base, 'approval_status' => 'draft'];
            $this->assertSame($scope->canView($user, $record), $scope->viewChecker($user)($record));
            $this->assertSame($scope->canCompare($user, $record), $scope->compareChecker($user)($record));
        }
        $entry = collect(app(ProgramManifest::class)->reference()['programs'])->firstWhere('id', $base);
        $this->assertSame(['agriculture:animal-science'], array_column($entry['departments'], 'id'));
        $this->assertSame('primary', $entry['departments'][0]['role']);
    }

    public function test_a_draft_request_is_not_offered_to_its_department(): void
    {
        $chair = $this->departmentChair('agriculture:animal-science');
        $program = $this->requestedProgram($chair, 'agriculture', 'agriculture:animal-science', 'draft');

        $this->assertFalse(app(AccessScope::class)->assigned($chair, $program->programKey()));
    }

    public function test_an_unknown_department_grants_no_one(): void
    {
        $chair = $this->departmentChair('agriculture:animal-science');
        // A department that is not (or no longer) in the inventory.
        $program = $this->requestedProgram($chair, 'agriculture', 'agriculture:engineering-science');

        $this->assertFalse(app(AccessScope::class)->assigned($chair, $program->programKey()));
        $entry = collect(app(ProgramManifest::class)->reference()['programs'])->firstWhere('id', $program->programKey());
        $this->assertSame([], $entry['departments']);
    }

    public function test_chairs_with_a_program_list_keep_the_college_rule(): void
    {
        $listChair = auth()->user(); // Tests\TestCase chair: every manifest program, no department.
        $program = $this->requestedProgram($this->departmentChair('agriculture:crop-science'), 'agriculture', 'agriculture:crop-science');

        $this->assertTrue(app(AccessScope::class)->assigned($listChair, $program->programKey()));
    }

    public function test_a_new_request_records_the_requesting_chairs_department(): void
    {
        $this->actingAs($this->departmentChair('agriculture:animal-science'))->post('/curricula/programs', [
            'college' => 'agriculture', 'name' => 'Bachelor of Science in Ownership Test Program',
        ])->assertRedirect();

        $this->assertSame('agriculture:animal-science', RequestedProgram::firstOrFail()->department_key);
    }

    public function test_a_chair_without_a_department_records_none(): void
    {
        $this->post('/curricula/programs', [
            'college' => 'agriculture', 'name' => 'Bachelor of Science in Ownership Test Program',
        ])->assertRedirect();

        $this->assertNull(RequestedProgram::firstOrFail()->department_key);
    }

    public function test_changing_the_college_clears_the_department(): void
    {
        // The TestCase chair has every manifest program, so it may request programs in several colleges.
        $this->post('/curricula/programs', [
            'college' => 'agriculture', 'name' => 'Bachelor of Science in Ownership Test Program',
        ])->assertRedirect();
        $program = RequestedProgram::firstOrFail();
        $program->forceFill(['department_key' => 'agriculture:crop-science'])->save(); // As if Admin had set it.
        $url = '/curricula/programs/'.$program->id;

        $this->put($url, [
            'college' => 'agriculture', 'name' => 'Bachelor of Science in Ownership Test Program Renamed', 'revision' => 1,
        ])->assertRedirect();
        $this->assertSame('agriculture:crop-science', $program->fresh()->department_key);

        $this->put($url, [
            'college' => 'science', 'name' => 'Bachelor of Science in Ownership Test Program Renamed',
            'revision' => $program->fresh()->edit_count,
        ])->assertRedirect();
        $this->assertSame('science', $program->fresh()->college_key);
        $this->assertNull($program->fresh()->department_key);
    }

    public function test_admin_moves_the_program_and_access_moves_with_it(): void
    {
        $animal = $this->departmentChair('agriculture:animal-science');
        $crop = $this->departmentChair('agriculture:crop-science');
        $program = $this->requestedProgram($animal, 'agriculture', 'agriculture:animal-science');

        $this->actingAs($this->admin)
            ->put('/curricula/programs/'.$program->id.'/department', ['department' => 'agriculture:crop-science'])
            ->assertStatus(303)
            ->assertRedirect(route('curricula.programs.show', $program->id))
            ->assertSessionHas('curriculum-success', 'Owning department saved.');

        $this->assertSame('agriculture:crop-science', $program->fresh()->department_key);
        $scope = app(AccessScope::class);
        $this->assertFalse($scope->assigned($animal, $program->programKey()));
        $this->assertTrue($scope->assigned($crop, $program->programKey()));
    }

    public function test_only_admin_sets_the_department(): void
    {
        $chair = $this->departmentChair('agriculture:animal-science');
        $program = $this->requestedProgram($chair, 'agriculture', 'agriculture:animal-science');
        $oloi = User::factory()->create();
        $oloi->assignRole(Roles::OLOI_APPROVER);

        foreach ([$chair, $oloi] as $user) {
            $this->actingAs($user)
                ->put('/curricula/programs/'.$program->id.'/department', ['department' => 'agriculture:crop-science'])
                ->assertForbidden();
        }
        $this->assertSame('agriculture:animal-science', $program->fresh()->department_key);
    }

    public function test_department_must_belong_to_the_programs_college(): void
    {
        $program = $this->requestedProgram($this->departmentChair('agriculture:animal-science'), 'agriculture', 'agriculture:animal-science');

        foreach (['science:chemistry', ''] as $department) {
            $this->actingAs($this->admin)
                ->putJson('/curricula/programs/'.$program->id.'/department', ['department' => $department])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('department');
        }
        $this->assertSame('agriculture:animal-science', $program->fresh()->department_key);
    }

    public function test_the_page_shows_the_form_to_admin_and_the_name_to_others(): void
    {
        $chair = $this->departmentChair('agriculture:animal-science');
        $program = $this->requestedProgram($chair, 'agriculture', 'agriculture:animal-science');
        $name = collect(app(ProgramManifest::class)->reference()['departments'])
            ->firstWhere('id', 'agriculture:animal-science')['name'];
        $url = '/curricula/programs/'.$program->id;

        $this->actingAs($this->admin)->get($url)->assertOk()
            ->assertSee('Owning department')
            ->assertSee('Save department')
            ->assertSee($name);
        $this->actingAs($chair)->get($url)->assertOk()
            ->assertSee($name)
            ->assertSee('Chairs of '.$name.' can now create curricula for this program.')
            ->assertDontSee('Save department');

        $unowned = $this->requestedProgram($chair, 'agriculture', 'agriculture:engineering-science');
        $this->actingAs($chair)->get('/curricula/programs/'.$unowned->id)->assertOk()
            ->assertSee('No department yet')
            ->assertSee('Admin must set the owning department before Department Chairs can create curricula for it.');
    }

    public function test_department_chair_list_pages_do_not_query_once_per_requested_program(): void
    {
        $chair = $this->departmentChair('agriculture:animal-science');
        $first = $this->requestedProgram($chair, 'agriculture', 'agriculture:animal-science', majors: ['Dairy']);
        $pages = ['/', '/curricula/create', '/curricula/drafts'];
        $this->actingAs($chair);
        $this->get('/curricula/create')->assertOk()->assertSee($first->name);
        $before = array_map(fn (string $page) => $this->queriesFor($page), $pages);

        foreach (range(1, 4) as $more) {
            $this->requestedProgram($chair, 'agriculture', 'agriculture:animal-science', majors: ['Dairy']);
        }

        $this->assertSame(array_combine($pages, $before), array_combine($pages, array_map(fn (string $page) => $this->queriesFor($page), $pages)));
        $this->get('/curricula/create')->assertOk()->assertSee($first->name);
    }

    public function test_admin_can_reach_program_requests_from_the_menu(): void
    {
        $this->actingAs($this->admin)->get('/')->assertOk()
            ->assertSee('href="'.route('curricula.programs').'"', false);
    }

    /** How many database queries one GET of $page runs (every connection). */
    private function queriesFor(string $page): int
    {
        $count = 0;
        $listener = function () use (&$count) {
            $count++;
        };
        Event::listen(QueryExecuted::class, $listener);
        $this->get($page)->assertOk();
        Event::forget(QueryExecuted::class);

        return $count;
    }

    /** A Department Chair assigned by Admin to $department (`<college>:<department>`). */
    private function departmentChair(string $department): User
    {
        $user = User::factory()->create();
        $user->assignRole(Roles::CHAIR);
        app(AccessManager::class)->assignDepartment(
            $this->admin,
            $user,
            Roles::CHAIR,
            Str::before($department, ':'),
            $department,
        );

        return $user->fresh();
    }

    /** A program request row; $department is set only when given (it is not mass assignable). */
    private function requestedProgram(
        User $author,
        string $college,
        ?string $department,
        string $status = 'approved',
        array $majors = [],
    ): RequestedProgram {
        $number = ++$this->requests;
        $name = 'Bachelor of Science in Ownership Test Program '.Str::of('ABCDEFGHIJ')->substr($number - 1, 1);
        $program = RequestedProgram::create([
            'id' => (string) Str::uuid(), 'user_id' => $author->getKey(), 'college_key' => $college,
            'name' => $name, 'identity_hash' => hash('sha256', mb_strtolower($name)),
            'status' => $status, 'edit_count' => 1, 'history' => [], 'course_id' => 1001,
            'mapping_database' => ':memory:', 'checklist_structure' => 'separate',
        ]);
        if ($department !== null) {
            $program->forceFill(['department_key' => $department])->save();
        }
        foreach ($majors as $position => $majorName) {
            $id = (string) Str::uuid();
            ProgramMajor::create([
                'id' => $id, 'program_request_id' => $program->id, 'entry_key' => $program->programKey().'-major-'.$id,
                'name' => $majorName, 'name_key' => hash('sha256', mb_strtolower($majorName)), 'position' => $position,
            ]);
        }

        return $program->fresh(['majors']);
    }
}
