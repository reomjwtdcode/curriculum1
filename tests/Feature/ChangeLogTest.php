<?php

namespace Tests\Feature;

use App\Models\Cais\ChangeLogEntry;
use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\OadDetail;
use App\Models\User;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\ChangeLog\ChangeLog;
use App\Services\Curriculum\Import\ImportStore;
use App\Services\Curriculum\Validation\CourseIdentity;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Fixtures\PublishesApprovedCurricula;
use Tests\TestCase;

/** The change log (logsheet): what is logged, what each line says, who may see it, and the copied-in history. */
class ChangeLogTest extends TestCase
{
    use PublishesApprovedCurricula;

    private const BSIT = 'bachelor-of-science-in-information-technology';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->withCredentials();
    }

    private function user(string $role, string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole($role);

        return $user;
    }

    /** A saved draft proposal with the program outcomes a submission needs. */
    private function submittableDraft(array $rows): string
    {
        $id = app(ImportStore::class)->saveManual((string) Str::uuid(), 'owner', ['program' => self::BSIT, 'title' => 'BSIT 2024'], $rows);
        $peo = '11111111-1111-4111-8111-111111111111';
        $outcomes = [];
        foreach (['all_programs', 'ite_disciplines', 'program_specific'] as $group) {
            $outcomes[$group] = [['code' => 'a', 'description' => 'Outcome.', 'statement' => 'Outcome statement.', 'peo_ids' => [$peo]]];
        }
        $this->changeSavedRecord($id, ['program_outcomes' => $outcomes, 'program_objectives' => [
            'introduction' => '', 'outcome_introduction' => '', 'items' => [['id' => $peo, 'description' => 'Professional competence.']],
        ]]);

        return $id;
    }

    /** @return list<array{change: string, details: list<string>, who: string, version: string}> newest first */
    private function lines(string $id): array
    {
        $series = CurriculumPublication::where('record_id', $id)->value('series_id')
            ?? \App\Models\Cais\CurriculumProposal::where('record_id', $id)->value('series_id');

        return app(ChangeLog::class)->forSeries($series)->all();
    }

    public function test_saving_editing_and_reviewing_are_logged_with_who_and_what(): void
    {
        $chair = auth()->user();
        $id = $this->submittableDraft([$this->bsitRow(), $this->bsitRow(['code' => 'IT 1200', 'title' => 'Programming 1'])]);
        $this->assertSame(['Curriculum created'], array_column($this->lines($id), 'change'));
        $this->assertSame(['Manual entry, 2 checklist rows.'], $this->lines($id)[0]['details']);
        $this->assertSame('Test chair', $this->lines($id)[0]['who']);

        // The Chair edits two subjects through the editor.
        $page = $this->get('/curricula/create')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $record = $this->savedRecord($id);
        $rows = app(CourseIdentity::class)->editorRows($id, $record['subjects']);
        $rows[0] = [...$rows[0], 'lecture_units' => '4', 'units' => '4'];
        $rows[1]['title'] = 'Programming 1 (revised)';
        $this->postJson('/curricula/'.$id.'/revisions', [
            'draftToken' => $page->viewData('draftToken'), 'title' => 'BSIT 2024', 'effectiveYear' => '2025',
            'rows' => $rows, 'expectedRevision' => $record['edit_count'], 'reviewed' => true,
        ])->assertOk();
        $edit = $this->lines($id)[0];
        $this->assertSame('Edits saved', $edit['change']);
        $this->assertSame('Proposal', $edit['version']);
        $this->assertSame([
            'Changed IT 1100 Computing & Society: Units, Lecture units.',
            'Changed IT 1200 Programming 1 (revised): Descriptive title.',
            'Also changed: Effective year.',
        ], $edit['details']);

        // Submit, then OLOI returns it. The remark text is not copied into the log.
        $this->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'submit'])->assertRedirect()->assertSessionHasNoErrors();
        $oloi = $this->user(Roles::OLOI, 'Olivia OLOI');
        $this->actingAs($oloi)->post('/curricula/'.$id.'/approval', [
            'confirmed' => true, 'action' => 'return-draft', 'remarks' => 'Secret remark text.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(
            ['Returned by OLOI', 'Submitted to OLOI', 'Edits saved', 'Curriculum created'],
            array_column($this->lines($id), 'change'),
        );
        $this->assertSame(['Returned for draft corrections.', 'With remarks (shown with the curriculum).'], $this->lines($id)[0]['details']);
        $saved = ChangeLogEntry::where('record_id', $id)->where('action', ChangeLog::RETURN)->firstOrFail();
        $this->assertSame(['Olivia OLOI', 'OLOI'], [$saved->actor_name, $saved->actor_role]);
        $this->assertStringNotContainsString('Secret remark text', json_encode(ChangeLogEntry::all()->toArray()));

        // A refused action writes nothing.
        $count = ChangeLogEntry::count();
        $this->postJson('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'approve'])->assertUnprocessable();
        $this->assertSame($count, ChangeLogEntry::count());

        // The page and the PDF, for the Chair.
        $this->actingAs($chair)->get('/curricula/'.$id.'/change-log')->assertOk()
            ->assertSee('Change log')->assertSee('Olivia OLOI')->assertSee('Returned for draft corrections.')
            ->assertSee('Changed IT 1200 Programming 1 (revised): Descriptive title.')
            ->assertSee(route('curricula.change-log.download', $id), false)
            ->assertDontSee('Secret remark text');
        $pdf = $this->get('/curricula/'.$id.'/change-log/download')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('-change-log.pdf', $pdf->headers->get('Content-Disposition'));
        $this->get('/?curriculum='.$id.'&scope=all')->assertOk()->assertSee(route('curricula.change-log', $id), false);
    }

    public function test_approvals_versions_oad_details_and_removal_are_logged(): void
    {
        $id = $this->publishApproved([$this->bsitRow()]);
        $admin = $this->user(Roles::ADMIN, 'Ada Admin');
        $this->actingAs($admin);

        $this->put('/curricula/'.$id.'/oad-details', ['bor_resolution' => '123', 'form_code' => ''])->assertRedirect();
        $this->put('/curricula/'.$id.'/oad-details', ['bor_resolution' => '123', 'form_code' => ''])->assertRedirect();
        $this->put('/curricula/'.$id.'/version', ['version' => 4, 'expected_version' => 1])->assertRedirect();
        $lines = $this->lines($id);
        $this->assertSame(['Version number changed', 'OAD details changed'], array_slice(array_column($lines, 'change'), 0, 2));
        $this->assertSame(['From Version 1 to Version 4.'], $lines[0]['details']);
        $this->assertSame('Version 4', $lines[0]['version']);
        // Saving the same OAD details again is not a change.
        $this->assertSame(['BOR Resolution No.: empty changed to 123.'], $lines[1]['details']);
        $this->assertSame(1, ChangeLogEntry::where('action', ChangeLog::OAD_DETAILS)->count());

        $this->deleteJson('/curricula/'.$id)->assertOk();
        $this->assertSame(1, ChangeLogEntry::where('record_id', $id)->where('action', ChangeLog::REMOVE)->count());
        $this->deleteJson('/curricula/'.$id)->assertOk();
        $this->assertSame(1, ChangeLogEntry::where('record_id', $id)->where('action', ChangeLog::REMOVE)->count(), 'Removing again adds nothing.');
        // The lines stay after removal; the page itself is gone with the curriculum.
        $this->get('/curricula/'.$id.'/change-log')->assertNotFound();
    }

    public function test_approval_by_oloi_and_by_ched_read_as_two_steps(): void
    {
        $id = $this->submittableDraft([$this->bsitRow()]);
        $this->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'submit'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->user(Roles::OLOI, 'Olivia OLOI'));
        $this->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'approve-oloi'])->assertRedirect()->assertSessionHasNoErrors();
        config(['curriculum_publication.enabled' => true]);
        $this->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'approve'])->assertRedirect()->assertSessionHasNoErrors();

        $lines = $this->lines($id);
        $this->assertSame(['Approved by CHED (recorded by OLOI)', 'Version 1'], [$lines[0]['change'], $lines[0]['version']]);
        $this->assertSame(['Approved by OLOI, waiting for CHED', 'Proposal'], [$lines[1]['change'], $lines[1]['version']]);
    }

    public function test_who_may_see_the_change_log(): void
    {
        $draft = app(ImportStore::class)->saveManual((string) Str::uuid(), 'owner', ['program' => self::BSIT, 'title' => 'BSIT 2024'], [$this->bsitRow()]);
        $approved = $this->publishApproved([$this->bsitRow()]);
        foreach ([Roles::ADMIN, Roles::OLOI] as $role) {
            $this->actingAs($this->user($role, $role.' user'));
            $this->get('/curricula/'.$draft.'/change-log')->assertOk();
            $this->get('/curricula/'.$draft.'/change-log/download')->assertOk();
        }

        // A Chair for another program: not visible at all.
        $other = $this->user(Roles::CHAIR, 'Other chair');
        $other->curriculumPrograms()->create(['program_key' => 'bachelor-of-science-in-agriculture']);
        $this->actingAs($other);
        $this->get('/curricula/'.$draft.'/change-log')->assertForbidden();
        $this->get('/curricula/'.$draft.'/change-log/download')->assertForbidden();

        // Someone who may only view approved curricula (no module role) sees the curriculum but not its log.
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('curricula.view-approved');
        $this->actingAs($viewer);
        $this->get('/?curriculum='.$approved.'&scope=all')->assertOk()->assertDontSee(route('curricula.change-log', $approved), false);
        $this->get('/curricula/'.$approved.'/change-log')->assertForbidden();

        $this->actingAs($this->user(Roles::ADMIN, 'Admin'));
        $this->get('/curricula/manual-'.str_repeat('f', 64).'/change-log')->assertNotFound();
    }

    public function test_the_migration_copies_existing_history_and_marks_where_the_log_starts(): void
    {
        $id = $this->publishApproved([$this->bsitRow()]);
        $oloi = $this->user(Roles::OLOI, 'Olivia OLOI');
        $admin = $this->user(Roles::ADMIN, 'Ada Admin');
        $this->changeSavedRecord($id, [
            'created_at' => '2026-10-01T08:00:00+08:00',
            'approval_history' => [
                ['from' => 'draft', 'to' => 'submitted', 'user_id' => (string) auth()->id(), 'at' => '2026-10-02T08:00:00+08:00', 'remarks' => null],
                ['from' => 'submitted', 'to' => 'returned', 'user_id' => (string) $oloi->id, 'at' => '2026-10-03T08:00:00+08:00', 'remarks' => 'Fix it.'],
                ['from' => 'returned', 'to' => 'submitted', 'user_id' => (string) auth()->id(), 'at' => '2026-10-04T08:00:00+08:00', 'remarks' => null],
                ['from' => 'submitted', 'to' => 'approved', 'user_id' => (string) $oloi->id, 'at' => '2026-10-05T08:00:00+08:00', 'remarks' => null],
            ],
            'version_history' => [['from' => 1, 'to' => 2, 'actor_id' => (string) $admin->id, 'at' => '2026-10-06T08:00:00+08:00']],
            'review_management_history' => [['action' => 'delete-remark', 'actor_id' => (string) $admin->id, 'at' => '2026-10-07T08:00:00+08:00']],
        ]);
        OadDetail::create(['record_id' => $id, 'bor_resolution' => '45', 'updated_by' => (string) $admin->id]);

        // Run the migration on the test CAIS database, as `migrate --database=…` would.
        $default = config('database.default');
        config(['database.default' => config('curriculum.connection')]);
        $migration = require database_path('migrations/cais/2026_11_18_000001_create_curriculum_change_log.php');
        $migration->down();
        $migration->up();
        config(['database.default' => $default]);

        $lines = $this->lines($id);
        // The OAD details row was saved just now; the start marker is written last, so it reads as the newest line.
        $this->assertSame([
            'Change log started', 'OAD details changed', 'OLOI remark deleted by Admin', 'Version number changed',
            'Approved by OLOI and CHED', 'Submitted to OLOI', 'Returned by OLOI', 'Submitted to OLOI', 'Curriculum created',
        ], array_column($lines, 'change'));
        $returned = $lines[6];
        $this->assertSame('Olivia OLOI', $returned['who'], 'Names of copied lines are looked up from the user ID.');
        $this->assertSame(['With remarks (shown with the curriculum).', 'Copied from the saved history.'], $returned['details']);
        $this->assertSame('Test chair', $lines[8]['who']);
        $this->assertStringContainsString('Edits saved before this date were not recorded.', $lines[0]['details'][0]);
        $this->assertSame(1, ChangeLogEntry::where('action', ChangeLog::LOG_START)->count());
    }
}
