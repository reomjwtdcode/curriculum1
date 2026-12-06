<?php

namespace Tests\Feature;

use App\Models\Cais\Curriculum;
use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\CurriculumVersion;
use App\Models\Cais\OadDetail;
use App\Models\Cais\Program;
use App\Models\Cais\Subject;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Publication\Publisher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CurriculumPublicationTest extends TestCase
{
    private const PROGRAM = 'bachelor-of-science-in-agriculture';

    private const PEO_ID = '11111111-1111-4111-8111-111111111111';

    /** In-memory fixture records keyed by record ID (no JSON files). */
    private array $fixtures = [];

    public function test_admin_deletes_parent_remarks_and_resets_approval_without_changing_versions_or_subjects(): void
    {
        $first = $this->record('review-admin-first', ['college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => [],
            'approval_remarks' => 'Remove this remark.', 'approval_history' => [
                ['from' => 'submitted', 'to' => 'returned', 'remarks' => 'Retain this remark.', 'at' => '2026-11-01T00:00:00Z'],
                ['from' => 'submitted', 'to' => 'approved', 'remarks' => 'Remove this remark.', 'at' => '2026-11-02T00:00:00Z'],
            ]]);
        app(Publisher::class)->publish($this->fixture($first));
        $second = $this->record('review-admin-second', ['version' => 2, 'series_id' => $first, 'revision_of' => $first,
            'college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => []]);
        app(Publisher::class)->publish($this->fixture($second));
        $publication = CurriculumPublication::where('record_id', $first)->firstOrFail();
        $subjects = Subject::all()->toArray();
        $admin = \App\Models\User::factory()->create();
        $admin->assignRole('OAD Admin');
        $this->actingAs($admin)->get('/?curriculum='.$second)->assertOk()->assertSee('Delete remark')->assertSee('Remove approval/status');
        $token = \App\Services\Curriculum\Approval\ReviewManagement::token($publication->record());
        $url = '/curricula/'.$first.'/review-management';
        $payload = ['action' => 'delete-remark', 'review_token' => $token, 'remark_key' => '1',
            'confirmed' => true, 'catalog_curriculum' => $second, 'return_filters' => ['college' => 'agriculture', 'scope' => 'all']];
        foreach (['Department Chair', 'OLOI Approver'] as $role) {
            $user = \App\Models\User::factory()->create();
            $user->assignRole($role);
            $this->actingAs($user)->postJson($url, $payload)->assertForbidden();
        }
        $this->actingAs($admin)->postJson($url, [...$payload, 'confirmed' => false])->assertUnprocessable();
        $this->post($url, $payload)->assertStatus(303)->assertRedirect(route('curricula.index', [
            'college' => 'agriculture', 'scope' => 'all', 'curriculum' => $second,
        ], false));
        $saved = $publication->fresh()->record();
        $this->assertNull($saved['approval_remarks']);
        $this->assertNull($saved['approval_history'][1]['remarks']);
        $this->assertSame('approved', $saved['approval_history'][1]['to']);
        $this->assertSame('Retain this remark.', $saved['approval_history'][0]['remarks']);
        $this->get('/?curriculum='.$second)->assertOk()->assertDontSee('Remove this remark.')->assertSee('Retain this remark.');
        $this->postJson($url, $payload)->assertUnprocessable()->assertJsonValidationErrors('review_management');

        CurriculumVersion::where('curriculum_id', $publication->curriculum_id)->update(['status' => 1]);
        $this->postJson($url, ['action' => 'reset-status', 'review_token' => \App\Services\Curriculum\Approval\ReviewManagement::token($saved), 'confirmed' => true])->assertOk();
        $saved = $publication->fresh()->record();
        $this->assertSame('draft', $saved['approval_status']);
        $this->assertSame(1, $saved['version']);
        $this->assertSame('Retain this remark.', $saved['approval_history'][0]['remarks']);
        $this->assertNull($publication->fresh()->curriculum->approved_date);
        $this->assertSame(0, (int) CurriculumVersion::where('curriculum_id', $publication->curriculum_id)->value('status'));
        $this->assertSame($subjects, Subject::all()->toArray());
        $this->assertSame($first, app(\App\Services\Curriculum\Catalog\Snapshots::class)->find($first)->record_id);
        $this->get('/?curriculum='.$first)->assertOk()->assertSee('Draft')->assertDontSee('Edit curriculum');
        $this->get('/curricula/'.$first.'/download')->assertForbidden();
        $this->assertSame('approved', CurriculumPublication::where('record_id', $second)->firstOrFail()->record()['approval_status']);
    }

    public function test_admin_resets_proposal_status_and_deletes_legacy_remarks_without_creating_publications(): void
    {
        $admin = \App\Models\User::factory()->create();
        $admin->assignRole('OAD Admin');
        $this->actingAs($admin);
        foreach (['submitted', 'returned'] as $status) {
            $id = 'manual-'.hash('sha256', 'review-'.$status);
            $record = ['id' => $id, 'version' => null, 'is_proposal' => true, 'approval_status' => $status,
                'approval_remarks' => 'Legacy remark', 'edit_count' => 4, 'returned_edit_count' => 4, 'subjects' => []];
            $proposal = \App\Models\Cais\CurriculumProposal::create(['record_id' => $id, 'course_id' => 10, 'open_series_id' => $id, 'source_record' => $record]);
            $url = '/curricula/'.$id.'/review-management';
            $this->postJson($url, ['action' => 'reset-status', 'confirmed' => true,
                'review_token' => \App\Services\Curriculum\Approval\ReviewManagement::token($record)])->assertOk();
            $record = $proposal->fresh()->record();
            $this->assertSame('draft', $record['approval_status']);
            $this->assertNull($record['version']);
            $this->assertSame(4, $record['edit_count']);
            $this->assertArrayNotHasKey('returned_edit_count', $record);
            $this->postJson($url, ['action' => 'delete-remark', 'remark_key' => 'current', 'confirmed' => true,
                'review_token' => \App\Services\Curriculum\Approval\ReviewManagement::token($record)])->assertOk();
            $this->assertSame([], app(\App\Services\Curriculum\Approval\Remarks::class)->collect($proposal->fresh()->record()));
            $proposal->removed_at = now();
            $proposal->save();
            $this->postJson($url, ['action' => 'reset-status', 'confirmed' => true,
                'review_token' => \App\Services\Curriculum\Approval\ReviewManagement::token($proposal->fresh()->record())])->assertNotFound();
        }
        $this->assertSame(0, CurriculumPublication::count());
    }

    public function test_admin_can_reset_after_deleting_old_versions_and_next_approval_uses_the_reset_number(): void
    {
        $first = $this->record('reset-first', ['college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => []]);
        app(Publisher::class)->publish($this->fixture($first));
        $second = $this->record('reset-second', ['version' => 2, 'series_id' => $first, 'revision_of' => $first]);
        app(Publisher::class)->publish($this->fixture($second));
        $third = $this->record('reset-third', ['version' => 3, 'series_id' => $first, 'revision_of' => $second,
            'college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => []]);
        app(Publisher::class)->publish($this->fixture($third));
        $admin = \App\Models\User::factory()->create();
        $admin->assignRole(Roles::SUPER_ADMIN);
        $this->actingAs($admin)->put('/curricula/'.$third.'/version', ['version' => 1, 'expected_version' => 3])
            ->assertSessionHasErrors('version');
        $this->deleteJson('/curricula/'.$first, ['scope' => 'selected', 'versions' => [$first, $second]])->assertOk();
        $archives = CurriculumPublication::whereNotNull('removed_at')->get()->toArray();
        $subjects = Subject::all()->toArray();
        $response = $this->post('/curricula/'.$third.'/version', ['_method' => 'PUT', 'version' => '1', 'expected_version' => '3'])
            ->assertStatus(303)->assertSessionHasNoErrors();
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('Version 1')->assertDontSee('Version 3');
        $publication = CurriculumPublication::where('record_id', $third)->firstOrFail();
        $this->assertSame(1, $publication->record()['version']);
        $this->assertSame(1, (int) CurriculumVersion::where('curriculum_id', $publication->curriculum_id)->value('version_number'));
        $this->assertSame($archives, CurriculumPublication::whereNotNull('removed_at')->get()->toArray());
        $this->assertSame($subjects, Subject::all()->toArray());

        $id = 'manual-'.hash('sha256', 'after-reset');
        $record = [...$publication->record(), 'id' => $id, 'version' => null, 'is_proposal' => true,
            'revision_of' => $third, 'base_version' => 1, 'approval_status' => 'submitted', 'reviewed' => true, 'edit_count' => 1];
        $record['subjects'][0]['lecture_units'] = '3';
        $record['subjects'][0]['laboratory_units'] = '0';
        \App\Models\Cais\CurriculumProposal::create([
            'record_id' => $id, 'course_id' => 10, 'open_series_id' => $first, 'source_record' => $record,
        ]);
        $oloi = \App\Models\User::factory()->create();
        $oloi->assignRole('OLOI Approver');
        $this->actingAs($oloi)->post('/curricula/'.$id.'/approval', ['action' => 'approve', 'ched_noted_on' => '2026-11-20', 'confirmed' => true])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, CurriculumPublication::where('record_id', $id)->firstOrFail()->record()['version']);
        $this->assertSame($archives, CurriculumPublication::whereNotNull('removed_at')->get()->toArray());
    }

    public function test_admin_sets_and_resets_versions_without_editing_content_or_scheduling(): void
    {
        $id = $this->record('admin-version', ['college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => []]);
        app(Publisher::class)->publish($this->fixture($id));
        $publication = CurriculumPublication::firstOrFail();
        $original = $publication->record();
        $subjects = Subject::all()->toArray();
        $admin = \App\Models\User::factory()->create();
        $admin->assignRole(Roles::SUPER_ADMIN);
        $this->actingAs($admin)->get('/?curriculum='.$id)->assertOk()
            ->assertSee('Set or reset version number')->assertSee('Delete curriculum')->assertDontSee('Edit curriculum')
            ->assertViewHas('scope', 'all');
        $this->get('/curricula/'.$id.'/edit')->assertForbidden();
        $this->postJson('/curricula/'.$id.'/revisions', [])->assertForbidden();
        $url = '/curricula/'.$id.'/version';
        $this->putJson($url, ['version' => 7, 'expected_version' => 1])->assertOk();
        $this->assertSame(7, (int) CurriculumVersion::firstOrFail()->version_number);
        $updated = $publication->fresh()->record();
        $this->assertSame($original['subjects'], $updated['subjects']);
        $this->assertSame($original['approval_status'], $updated['approval_status']);
        $this->assertSame((string) $admin->id, $updated['version_history'][0]['actor_id']);
        $this->putJson($url, ['version' => 2, 'expected_version' => 1])->assertUnprocessable();
        foreach ([0, -1, 1.5, 'bad', 2147483648] as $invalid) {
            $this->putJson($url, ['version' => $invalid, 'expected_version' => 7])->assertUnprocessable();
        }
        $this->put($url, ['version' => 1, 'expected_version' => 7])->assertStatus(303);
        $this->assertSame(1, (int) CurriculumVersion::firstOrFail()->version_number);
        $this->assertSame($subjects, Subject::all()->toArray());
        $this->assertSame(900, DB::table('tbl_class_schedule')->value('subject_code'));
        foreach (['Department Chair', 'OLOI Approver'] as $role) {
            $user = \App\Models\User::factory()->create();
            $user->assignRole($role);
            $this->actingAs($user)->putJson($url, ['version' => 2, 'expected_version' => 1])->assertForbidden();
            $this->deleteJson('/curricula/'.$id)->assertForbidden();
        }
        $this->actingAs($admin)->deleteJson('/curricula/'.$id)->assertOk();
        $this->assertNotNull($publication->fresh()->removed_at);
        $this->putJson($url, ['version' => 2, 'expected_version' => 1])->assertNotFound();
        $this->assertSame($subjects, Subject::all()->toArray());
    }

    public function test_admin_cannot_duplicate_versions_and_can_delete_proposals_with_their_series(): void
    {
        $id = $this->record('version-one');
        app(Publisher::class)->publish($this->fixture($id));
        $second = $this->record('version-two', ['version' => 2, 'series_id' => $id, 'revision_of' => $id]);
        app(Publisher::class)->publish($this->fixture($second));
        $admin = \App\Models\User::factory()->create();
        $admin->assignRole(Roles::SUPER_ADMIN);
        $this->actingAs($admin)->putJson('/curricula/'.$second.'/version', ['version' => 1, 'expected_version' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('version');
        $proposalId = 'manual-'.hash('sha256', 'admin-delete-proposal');
        $proposal = \App\Models\Cais\CurriculumProposal::create([
            'record_id' => $proposalId, 'course_id' => 10, 'open_series_id' => $id,
            'source_record' => [...CurriculumPublication::where('record_id', $second)->firstOrFail()->record(),
                'id' => $proposalId, 'is_proposal' => true, 'version' => null, 'approval_status' => 'submitted'],
        ]);
        $this->putJson('/curricula/'.$second.'/version', ['version' => 3, 'expected_version' => 2])->assertUnprocessable();
        $this->putJson('/curricula/'.$proposalId.'/version', ['version' => 1, 'expected_version' => 1])->assertNotFound();
        $this->deleteJson('/curricula/'.$id, ['scope' => 'selected', 'versions' => [$proposalId]])->assertOk();
        $this->assertNotNull($proposal->fresh()->removed_at);
        $this->assertNull($proposal->fresh()->open_series_id);
        $this->assertSame(2, CurriculumPublication::whereNull('removed_at')->count());
        $this->deleteJson('/curricula/'.$id, ['scope' => 'all'])->assertOk();
        $this->assertSame(0, CurriculumPublication::whereNull('removed_at')->count());
        $this->assertSame(2, CurriculumPublication::count());
        $this->assertSame(0, CurriculumVersion::where('status', 1)->count());
    }

    public function test_user_defined_sections_can_be_renamed_and_reordered_in_a_revision_without_reassigning_outcomes(): void
    {
        $this->withCredentials();
        $first = (string) \Illuminate\Support\Str::uuid();
        $second = (string) \Illuminate\Support\Str::uuid();
        $objectives = $this->objectives();
        $objectives['sections'] = [
            ['id' => $first, 'number' => '3.2.1', 'title' => 'General educational outcomes'],
            ['id' => $second, 'number' => '3.2.2', 'title' => 'Discipline outcomes'],
        ];
        $groups = $this->outcomes();
        $outcomes = [$first => $groups['all_programs'], $second => $groups['program_specific']];
        $id = $this->record('custom-sections', [
            'college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => [],
            'program_objectives' => $objectives, 'program_outcomes' => $outcomes,
            'subjects' => [[
                'code' => 'TEST 1100', 'title' => 'Course', 'units' => '3',
                'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => 'None',
                'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
                'elective_group' => '', 'source_page' => null,
            ]],
        ]);
        app(Publisher::class)->publish($this->fixture($id));
        $original = CurriculumPublication::firstOrFail()->record();
        $editor = \App\Models\User::factory()->create();
        $editor->assignRole('Department Chair');
        $editor->givePermissionTo(\App\Models\Permission::findOrCreate('curricula.revise-approved', 'web'));
        $editor->givePermissionTo(\App\Models\Permission::findOrCreate('curricula.view-approved', 'web'));
        $page = $this->actingAs($editor)->get('/curricula/'.$id.'/edit')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $objectives['sections'] = array_reverse($objectives['sections']);
        $objectives['sections'][0]['title'] = 'User renamed discipline outcomes';
        $proposalId = $this->postJson('/curricula/'.$id.'/revisions', [
            'draftToken' => $page->viewData('draftToken'), 'title' => $original['label'],
            'effectiveYear' => $original['effective_year'], 'rows' => $page->viewData('revision')['subjects'],
            'reviewed' => true, 'programObjectives' => $objectives,
        ])->assertOk()->json('data.id');
        $proposal = \App\Models\Cais\CurriculumProposal::where('record_id', $proposalId)->firstOrFail();
        $this->assertSame($objectives['sections'], $proposal->record()['program_objectives']['sections']);
        $this->assertSame($outcomes[$first], $proposal->record()['program_outcomes'][$first]);
        $this->assertSame($outcomes[$second], $proposal->record()['program_outcomes'][$second]);
        $this->assertSame($original, CurriculumPublication::firstOrFail()->record());
        $this->assertSame(1, CurriculumVersion::count());
    }

    public function test_a_draft_without_program_components_can_be_submitted_while_they_are_not_required(): void
    {
        $blankObjectives = ['introduction' => '', 'outcome_introduction' => '', 'title' => '', 'items' => [], 'sections' => []];
        $subject = [
            'code' => 'TEST 1100', 'title' => 'Course', 'units' => '3',
            'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => 'None',
            'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
            'elective_group' => '', 'source_page' => null,
        ];
        $id = $this->record('no-program-components', [
            'approval_status' => 'draft', 'program_outcomes' => [], 'program_objectives' => $blankObjectives,
            'subjects' => [$subject],
        ]);
        app(\App\Services\Curriculum\Draft\ProposalStore::class)->stage($this->fixture($id), auth()->user());
        $url = '/curricula/'.$id.'/approval';

        // Turned on, the old rule applies: blank components block the submission.
        config(['curriculum.require_program_components' => true]);
        $this->postJson($url, ['action' => 'submit', 'confirmed' => true])
            ->assertUnprocessable()->assertJsonValidationErrors(['programObjectives.title', 'programObjectives.items', 'programObjectives.sections']);

        // The default (off): the same draft is submitted.
        config(['curriculum.require_program_components' => false]);
        $this->post($url, ['action' => 'submit', 'confirmed' => true])->assertRedirect()->assertSessionHasNoErrors();
        $proposal = \App\Models\Cais\CurriculumProposal::where('record_id', $id)->firstOrFail();
        $this->assertSame('submitted', $proposal->record()['approval_status']);
    }

    public function test_program_components_are_not_required_by_default(): void
    {
        $this->assertFalse(config('curriculum.require_program_components'));
    }

    public function test_a_saved_proposal_with_an_unchecked_outcome_cannot_be_submitted_when_components_are_required(): void
    {
        config(['curriculum.require_program_components' => true]);
        $outcomes = $this->outcomes();
        $outcomes['ite_disciplines'][0]['peo_ids'] = [];
        $id = $this->record('unlinked-outcome', [
            'approval_status' => 'draft', 'program_outcomes' => $outcomes,
            'subjects' => [[
                'code' => 'TEST 1100', 'title' => 'Course', 'units' => '3',
                'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => 'None',
                'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
                'elective_group' => '', 'source_page' => null,
            ]],
        ]);
        $fixture = $this->fixture($id);
        app(\App\Services\Curriculum\Draft\ProposalStore::class)->stage($fixture, auth()->user());
        $this->postJson('/curricula/'.$id.'/approval', ['action' => 'submit', 'confirmed' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('programOutcomes.ite_disciplines.0.peo_ids');
        $proposal = \App\Models\Cais\CurriculumProposal::where('record_id', $id)->firstOrFail();
        $this->assertSame('draft', $proposal->record()['approval_status']);
        $this->assertSame(0, CurriculumVersion::count());
    }

    public function test_a_peo_only_edit_creates_a_revision_and_preserves_approved_objectives_and_relationships(): void
    {
        $this->withCredentials();
        $id = $this->record('peo-only', [
            'college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => [],
            'subjects' => [[
                'code' => 'TEST 1100', 'title' => 'Original course', 'units' => '3',
                'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => 'None',
                'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
                'elective_group' => '', 'source_page' => null,
            ]],
        ]);
        app(Publisher::class)->publish($this->fixture($id));
        $original = CurriculumPublication::firstOrFail()->record();
        $editor = \App\Models\User::factory()->create();
        $editor->assignRole('Department Chair');
        $editor->givePermissionTo(\App\Models\Permission::findOrCreate('curricula.revise-approved', 'web'));
        $editor->givePermissionTo(\App\Models\Permission::findOrCreate('curricula.view-approved', 'web'));
        $page = $this->actingAs($editor)->get('/curricula/'.$id.'/edit')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $legacyObjectives = $original['program_objectives'];
        $legacyObjectives['number'] = '';
        $legacyObjectives['title'] = 'Program Educational Objectives';
        $legacyObjectives['sections'] = app(\App\Services\Curriculum\Validation\ProgramOutcomes::class)
            ->legacySections($original['program_outcomes'], $original['base_program_name'] ?? $original['program_id']);
        $legacyOutcomes = $original['program_outcomes'];
        foreach ($legacyOutcomes as &$rows) {
            $rows[0]['id'] = (string) \Illuminate\Support\Str::uuid();
        }
        unset($rows);
        $this->postJson('/curricula/'.$id.'/revisions', [
            'draftToken' => $page->viewData('draftToken'), 'title' => $original['label'],
            'effectiveYear' => $original['effective_year'], 'rows' => $page->viewData('revision')['subjects'],
            'reviewed' => true, 'programObjectives' => $legacyObjectives, 'programOutcomes' => $legacyOutcomes,
        ])->assertUnprocessable()->assertJsonValidationErrors('rows');
        $objectives = $original['program_objectives'];
        $objectives['items'][0]['description'] = 'Revised educational objective.';
        $proposalId = $this->postJson('/curricula/'.$id.'/revisions', [
            'draftToken' => $page->viewData('draftToken'), 'title' => $original['label'],
            'effectiveYear' => $original['effective_year'], 'rows' => $page->viewData('revision')['subjects'],
            'reviewed' => true, 'programObjectives' => $objectives,
        ])->assertOk()->json('data.id');
        $proposal = \App\Models\Cais\CurriculumProposal::where('record_id', $proposalId)->firstOrFail();
        $this->assertSame($objectives, $proposal->record()['program_objectives']);
        $this->assertSame($original['program_outcomes'], $proposal->record()['program_outcomes']);
        $this->assertSame($original, CurriculumPublication::firstOrFail()->record());
        $this->assertSame(1, CurriculumVersion::count());
        $numberedObjectives = [...$objectives, 'number' => '3.1'];
        $this->postJson('/curricula/'.$proposalId.'/revisions', [
            'draftToken' => $page->viewData('draftToken'), 'title' => $original['label'],
            'effectiveYear' => $original['effective_year'], 'rows' => $proposal->record()['subjects'],
            'expectedRevision' => $proposal->record()['edit_count'], 'reviewed' => true,
            'programObjectives' => $numberedObjectives,
        ])->assertOk()->assertJsonPath('data.id', $proposalId);
        $this->assertSame('3.1', $proposal->fresh()->record()['program_objectives']['number']);
        $this->postJson('/curricula/'.$proposalId.'/revisions', [
            'draftToken' => $page->viewData('draftToken'), 'title' => $original['label'],
            'effectiveYear' => $original['effective_year'], 'rows' => $proposal->record()['subjects'],
            'expectedRevision' => $proposal->fresh()->record()['edit_count'], 'reviewed' => true,
            'programObjectives' => [...$numberedObjectives, 'title' => 'Graduate educational objectives'],
        ])->assertOk()->assertJsonPath('data.id', $proposalId);
        $this->assertSame('Graduate educational objectives', $proposal->fresh()->record()['program_objectives']['title']);
        $this->assertSame($original, CurriculumPublication::firstOrFail()->record());
    }

    public function test_outcome_only_revision_preserves_approved_history_and_requires_complete_groups_to_submit(): void
    {
        // Complete groups are required only while Program components are required (off by default).
        config(['curriculum.require_program_components' => true]);
        $this->withCredentials();
        $id = $this->record('outcome-revision', [
            'college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => [],
            'subjects' => [[
                'code' => 'TEST 1100', 'title' => 'Original course', 'units' => '3',
                'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => 'None',
                'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
                'elective_group' => '', 'source_page' => null,
            ]],
        ]);
        app(Publisher::class)->publish($this->fixture($id));
        $original = CurriculumPublication::firstOrFail()->record();
        $subjectIds = CurriculumPublication::firstOrFail()->subject_ids;
        $editor = \App\Models\User::factory()->create();
        $editor->assignRole('Department Chair');
        $editor->givePermissionTo(\App\Models\Permission::findOrCreate('curricula.revise-approved', 'web'));
        $editor->givePermissionTo(\App\Models\Permission::findOrCreate('curricula.view-approved', 'web'));
        $oloi = \App\Models\User::factory()->create();
        $oloi->assignRole('OLOI Approver');
        $this->actingAs($oloi)->get('/curricula/'.$id.'/edit')->assertForbidden();
        $page = $this->actingAs($editor)->get('/curricula/'.$id.'/edit')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->assertSame($original['program_outcomes'], $page->viewData('revision')['program_outcomes']);
        $outcomes = $original['program_outcomes'];
        $outcomes['program_specific'][0]['statement'] = 'Revised program outcome.';
        $body = [
            'draftToken' => $page->viewData('draftToken'), 'title' => $original['label'],
            'effectiveYear' => $original['effective_year'], 'reviewed' => true,
            'rows' => $page->viewData('revision')['subjects'], 'programOutcomes' => $outcomes,
        ];
        $proposalId = $this->postJson('/curricula/'.$id.'/revisions', $body)->assertOk()->json('data.id');
        $proposal = \App\Models\Cais\CurriculumProposal::where('record_id', $proposalId)->firstOrFail();
        $this->assertSame($outcomes, $proposal->record()['program_outcomes']);
        $this->assertSame($original, CurriculumPublication::where('record_id', $id)->firstOrFail()->record());
        $this->assertSame(1, CurriculumVersion::count());
        $this->get('/?curriculum='.$proposalId)->assertOk()->assertSee('Revised program outcome.');

        $resumed = $this->get('/curricula/'.$proposalId.'/edit')->assertOk();
        $body['rows'] = $resumed->viewData('revision')['subjects'];
        $body['draftToken'] = $resumed->viewData('draftToken');
        $incomplete = [...$body, 'unfinished' => true, 'reviewed' => false, 'expectedRevision' => 1];
        $incomplete['programOutcomes']['ite_disciplines'] = [];
        $this->postJson('/curricula/'.$proposalId.'/revisions', $incomplete)->assertOk();
        $this->postJson('/curricula/'.$proposalId.'/approval', ['action' => 'submit', 'confirmed' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('programOutcomes.ite_disciplines');
        $this->assertSame('draft', $proposal->fresh()->record()['approval_status']);
        $this->postJson('/curricula/'.$proposalId.'/revisions', [...$body, 'expectedRevision' => 2])->assertOk();
        $this->postJson('/curricula/'.$proposalId.'/approval', ['action' => 'submit', 'confirmed' => true])->assertRedirect();
        $this->get('/curricula/'.$proposalId.'/edit')->assertForbidden();
        $this->actingAs($oloi)->get('/?curriculum='.$proposalId)->assertOk()->assertSee('Revised program outcome.');
        $this->postJson('/curricula/'.$proposalId.'/approval', ['action' => 'approve', 'ched_noted_on' => '2026-11-20', 'confirmed' => true])->assertRedirect();
        $this->assertSame($original, CurriculumPublication::where('record_id', $id)->firstOrFail()->record());
        $published = CurriculumPublication::where('record_id', $proposalId)->firstOrFail();
        $this->assertSame(2, $published->record()['version']);
        $this->assertSame($outcomes, $published->record()['program_outcomes']);
        $this->assertSame($subjectIds, CurriculumPublication::where('record_id', $id)->firstOrFail()->subject_ids);
        $this->assertSame(900, DB::table('tbl_class_schedule')->value('subject_code'));
    }

    public function test_source_key_order_is_ignored_but_changed_values_are_rejected(): void
    {
        $publisher = app(Publisher::class);
        $id = $this->record('source-order');
        $publisher->publish($this->fixture($id));
        $source = CurriculumPublication::first()->record();
        $record = [...$source, 'approved_proposal' => true, 'version' => 2,
            'revision_of' => $id, 'series_id' => $id, 'base_version' => 1];
        $record['source'] = array_reverse($source['source'], true);
        $publisher->checkRevision($record, 10);
        $this->assertSame(1, Curriculum::count());
        foreach ([
            [...$record['source'], 'reference' => 'Changed source'],
            [...$record['source'], 'kind' => ['invalid']],
        ] as $changedSource) {
            try {
                $publisher->checkRevision([...$record, 'source' => $changedSource], 10);
                $this->fail('Changed source was accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('publication', $exception->errors());
            }
        }
    }

    public function test_approved_program_accepts_a_no_major_no_electives_curriculum_and_requires_separate_review(): void
    {
        $chair = auth()->user();
        $oloi = \App\Models\User::factory()->create();
        $oloi->assignRole('OLOI Approver');
        Schema::table('tbl_course', function (Blueprint $table) {
            $table->string('course_name')->nullable();
            $table->string('course_desc')->nullable();
        });
        DB::table('tbl_course')->where('course_id', 10)->update([
            'course_name' => 'BSAS', 'course_desc' => 'Bachelor of Science in Agricultural Systems',
        ]);
        config(['curriculum_publication.colleges' => ['agriculture' => 1]]);
        $this->post('/curricula/programs', ['college' => 'agriculture', 'name' => 'Bachelor of Science in Agricultural Systems'])->assertRedirect();
        $program = \App\Models\Curriculum\RequestedProgram::firstOrFail();
        $url = '/curricula/programs/'.$program->id.'/review';
        $this->post($url, ['action' => 'submit', 'confirmed' => true, 'revision' => 1])->assertRedirect();
        $this->actingAs($oloi)->post($url, ['action' => 'approve', 'confirmed' => true, 'revision' => 1, 'course_id' => 10])->assertRedirect();
        $this->assertSame(0, Curriculum::count());
        $this->actingAs($chair)->withCredentials();
        $page = $this->get('/curricula/create')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $body = [
            'draftToken' => $page->viewData('draftToken'), 'program' => $program->programKey(), 'major' => '',
            'title' => 'New program checklist', 'effectiveYear' => '', 'sourceReference' => '', 'reviewed' => true,
            'programOutcomes' => $this->outcomes(),
            'programObjectives' => $this->objectives(),
            'rows' => [['code' => 'AGRI 1100', 'title' => 'Agricultural Systems', 'units' => '3',
                'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => 'None',
                'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
                'elective_group' => '', 'source_page' => null]],
        ];
        $id = $this->postJson('/curricula/manual', $body)->assertOk()->json('data.id');
        $this->assertSame(0, Curriculum::count());
        $this->get('/?curriculum='.$id)->assertOk()->assertSee('New program checklist');
        $this->postJson('/curricula/'.$id.'/approval', ['action' => 'submit', 'confirmed' => true])->assertRedirect();
        $this->actingAs($oloi)->postJson('/curricula/'.$id.'/approval', ['action' => 'approve', 'ched_noted_on' => '2026-11-20', 'confirmed' => true])->assertRedirect();
        $this->assertSame(1, Curriculum::count());
        $this->assertSame(1, CurriculumVersion::first()->version_number);
        $this->assertNull(CurriculumPublication::first()->major_id);
        $this->assertSame('AGRI 1100', Subject::where('curriculum_id', Curriculum::first()->id)->value('code'));
        $this->assertSame(900, DB::table('tbl_class_schedule')->value('subject_code'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config([
            'database.connections.publication_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'database.default' => 'publication_test', 'curriculum.connection' => 'publication_test',
            'curriculum_publication.enabled' => true,
            'curriculum_publication.programs' => [self::PROGRAM => ['course_id' => 10, 'major_id' => null]],
        ]);
        DB::purge('publication_test');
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
        DB::table('tbl_course')->insert(['course_id' => 10, 'college_id' => 1]);
        DB::table('tbl_subjects')->insert(['id' => 900, 'code' => 'OLD', 'units' => 3, 'sched_id' => 'schedule-old']);
        DB::table('tbl_class_schedule')->insert(['schedid' => 'schedule-old', 'subject_code' => 900]);
        (require database_path('migrations/cais/2026_10_19_000001_add_curriculum_publications.php'))->up();
        Schema::table('curriculum_publications', fn (Blueprint $table) => $table->timestamp('removed_at')->nullable());
        (require database_path('migrations/cais/2026_10_21_000004_create_curriculum_proposals.php'))->up();
        (require database_path('migrations/cais/2026_11_16_000001_add_filter_columns_to_curriculum_records.php'))->up();
        (require database_path('migrations/cais/2026_11_18_000001_create_curriculum_change_log.php'))->up();
        (require database_path('migrations/cais/2026_11_18_000002_create_curriculum_semester_comments.php'))->up();
        // The final approval saves the date CHED noted the contents with the OAD details.
        (require database_path('migrations/cais/2026_11_17_000002_create_curriculum_oad_details.php'))->up();
        (require database_path('migrations/cais/2026_11_24_000002_let_oad_details_belong_to_proposals.php'))->up();
        (require database_path('migrations/cais/2026_12_06_000001_add_major_to_curriculum_versions.php'))->up();
    }

    private function record(string $seed = 'one', array $changes = []): string
    {
        $id = 'manual-'.hash('sha256', $seed);
        $record = array_replace([
            'id' => $id, 'program_id' => self::PROGRAM, 'label' => 'Reviewed curriculum', 'approval_status' => 'approved',
            'version' => 1, 'effective_year' => '2024-2025', 'source' => ['kind' => 'manual', 'pdf_path' => null, 'reference' => null],
            'program_outcomes' => $this->outcomes(),
            'program_objectives' => $this->objectives(),
            'subjects' => [[
                'code' => 'TEST 1100', 'title' => 'Source  title', 'units' => 3,
                'lecture_units' => '', 'laboratory_units' => '-', 'prerequisites' => 'NONE',
                'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
                'elective_group' => null, 'source_page' => null,
            ]],
        ], $changes);
        $this->fixtures[$id] = $record;

        return $id;
    }

    /** The approved fixture record created by record(); publish()/plan() take the record itself. */
    private function fixture(string $id): array
    {
        return $this->fixtures[$id];
    }

    private function outcomes(): array
    {
        $groups = [
            'all_programs' => [['code' => 'a', 'description' => 'Communicate effectively.']],
            'ite_disciplines' => [['code' => 'a', 'description' => 'Analyze computing problems.']],
            'program_specific' => [['code' => 'a', 'description' => 'Apply discipline knowledge.']],
        ];
        foreach ($groups as &$rows) {
            $rows[0]['statement'] = 'Outcome statement: '.$rows[0]['description'];
            $rows[0]['peo_ids'] = [self::PEO_ID];
        }
        unset($rows);

        return $groups;
    }

    private function objectives(): array
    {
        return ['introduction' => '', 'outcome_introduction' => '', 'items' => [
            ['id' => self::PEO_ID, 'description' => 'Demonstrate professional competence after graduation.'],
        ]];
    }

    public function test_published_specialization_choices_keep_labels_and_count_only_the_slot(): void
    {
        $row = ['code' => 'TEST 1100', 'title' => 'Professional elective', 'units' => 3,
            'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => 'None',
            'year_level' => 3, 'semester' => 1, 'entry_type' => 'Elective slot',
            'elective_group' => 'Professional Elective One', 'source_page' => null];
        $id = $this->record('shared-specialization', [
            'college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => [],
            'subjects' => [$row, [...$row, 'code' => 'TEST 1101', 'entry_type' => 'Elective option', 'specialization' => 'Track Alpha']],
        ]);
        app(Publisher::class)->publish($this->fixture($id));
        $saved = CurriculumPublication::where('record_id', $id)->firstOrFail()->record();
        $this->assertSame('Track Alpha', $saved['subjects'][1]['specialization']);
        $this->get('/?curriculum='.$id)->assertOk()->assertSee('Major / Specialization: Track Alpha');
        $grouped = app(\App\Services\Curriculum\Catalog\CatalogExplorer::class)->groupChecklist(
            array_map(fn ($subject) => [...$subject, 'curriculum_id' => $id], $saved['subjects']),
            $id,
        );
        $this->assertSame(3, $grouped['semesterSummaries']->sum('units'));
        $this->assertSame(1, $grouped['electiveOptionCount']);
    }

    public function test_explicit_revision_permission_proposals_save_in_place_lock_on_submission_and_only_approval_creates_version_two(): void
    {
        $this->withCredentials();
        $editor = \App\Models\User::factory()->create();
        $editor->assignRole('Department Chair');
        $editor->givePermissionTo(\App\Models\Permission::findOrCreate('curricula.revise-approved', 'web'));
        $editor->givePermissionTo(\App\Models\Permission::findOrCreate('curricula.view-approved', 'web'));
        $oloi = \App\Models\User::factory()->create();
        $oloi->assignRole('OLOI Approver');
        $chair = auth()->user();
        $id = $this->record('approved-original', [
            'college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => [],
            'subjects' => [[
                'code' => 'TEST 1100', 'title' => 'Original', 'units' => '3',
                'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => 'None',
                'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
                'elective_group' => '', 'source_page' => null,
            ]],
        ]);
        app(Publisher::class)->publish($this->fixture($id));
        $original = CurriculumPublication::first()->toArray();
        $this->actingAs($chair)->get('/curricula/'.$id.'/edit')->assertForbidden();
        $page = $this->actingAs($editor)->get('/curricula/'.$id.'/edit')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $body = ['draftToken' => $page->viewData('draftToken'), 'title' => 'Proposed edit',
            'effectiveYear' => '2024-2025', 'rows' => $page->viewData('revision')['subjects'], 'reviewed' => true];
        $proposalId = $this->postJson('/curricula/'.$id.'/revisions', $body)->assertOk()->json('data.id');
        $this->assertNotSame($id, $proposalId);
        $proposal = \App\Models\Cais\CurriculumProposal::where('record_id', $proposalId)->firstOrFail();
        $this->assertSame('draft', $proposal->record()['approval_status']);
        $this->assertNull($proposal->record()['version']);
        $this->get('/curricula/drafts')->assertOk()->assertSee('Proposed edit');
        $this->get('/curricula/'.$id.'/edit')->assertRedirect(route('curricula.edit', $proposalId));
        $edit = function () use ($proposalId) {
            $page = $this->get('/curricula/'.$proposalId.'/edit')->assertOk();
            $record = $page->viewData('revision');
            return ['draftToken' => $page->viewData('draftToken'), 'title' => $record['label'],
                'effectiveYear' => $record['effective_year'], 'rows' => $record['subjects'],
                'expectedRevision' => $record['edit_count'], 'reviewed' => true];
        };
        $body = $edit();
        $body['rows'][0]['title'] = '';
        $body['rows'][] = [
            'origin_token' => null, 'row_key' => (string) \Illuminate\Support\Str::uuid(),
            'code' => '', 'title' => '', 'lecture_units' => '0', 'laboratory_units' => '0', 'units' => '0',
            'prerequisites' => 'None', 'prerequisite_subjects' => [], 'prerequisite_text' => 'None',
            'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course', 'elective_group' => '', 'source_page' => null,
        ];
        $body['unfinished'] = true;
        $this->postJson('/curricula/'.$proposalId.'/revisions', $body)->assertOk()->assertJsonPath('data.id', $proposalId);
        $this->postJson('/curricula/'.$proposalId.'/revisions', $body)->assertUnprocessable();
        $this->postJson('/curricula/'.$proposalId.'/approval', ['confirmed' => true, 'action' => 'submit'])->assertUnprocessable();
        $body = $edit();
        $body['rows'][0]['title'] = 'Corrected';
        $body['rows'][1]['code'] = 'NEW 1101';
        $body['rows'][1]['title'] = 'Completed new subject';
        $body['rows'][0]['code'] = 'MATH 1100';
        $this->postJson('/curricula/'.$proposalId.'/revisions', $body)->assertUnprocessable()->assertJsonValidationErrors('rows.0.code');
        $body['rows'][0]['code'] = 'TEST 1200';
        $this->postJson('/curricula/'.$proposalId.'/revisions', $body)->assertOk()->assertJsonPath('data.id', $proposalId);
        $this->assertSame(1, CurriculumVersion::count());
        $this->assertSame(1, Curriculum::count());
        $this->assertSame(2, Subject::count());
        $url = '/curricula/'.$proposalId.'/approval';
        $this->post($url, ['confirmed' => true, 'action' => 'submit'])->assertRedirect();
        $this->get('/curricula/'.$proposalId.'/edit')->assertForbidden();
        $this->postJson('/curricula/'.$proposalId.'/revisions', $body)->assertForbidden();
        $this->actingAs($chair)->postJson('/curricula/'.$proposalId.'/revisions', $body)->assertForbidden();
        $this->actingAs($oloi)->post($url, ['confirmed' => true, 'action' => 'return-draft', 'remarks' => 'Please correct it.'])->assertRedirect();
        $this->postJson($url, ['confirmed' => true, 'action' => 'return-draft', 'remarks' => 'Duplicate'])->assertUnprocessable();
        $this->actingAs($editor)->postJson($url, ['confirmed' => true, 'action' => 'submit'])->assertUnprocessable();
        $body = $edit();
        // Only the subject from the approved version keeps its prefix locked; the one added in this proposal does not.
        $this->assertSame([0], $this->get('/curricula/'.$proposalId.'/edit')->viewData('lockedPrefixes'));
        $body['rows'][0]['title'] = 'Final correction';
        $body['rows'][1]['code'] = 'NEWER 1101';
        $this->postJson('/curricula/'.$proposalId.'/revisions', $body)->assertOk();
        $this->post($url, ['confirmed' => true, 'action' => 'submit'])->assertRedirect();
        $this->actingAs($oloi)->get('/?curriculum='.$proposalId.'&scope=all')->assertOk()
            ->assertSee('Approved by OLOI and CHED')->assertSee('Please correct it.');
        // Database JSON round trips can reorder object keys without changing source values.
        $proposal->refresh();
        $snapshot = $proposal->record();
        $snapshot['source'] = array_reverse($snapshot['source'], true);
        $proposal->update(['source_record' => $snapshot]);
        $this->post($url, ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20'])->assertRedirect()->assertSessionHasNoErrors();
        $official = CurriculumPublication::where('record_id', $proposalId)->firstOrFail();
        $this->assertSame(2, $official->record()['version']);
        $this->assertSame([1, 2], CurriculumVersion::orderBy('id')->pluck('version_number')->all());
        $this->assertSame(1, CurriculumVersion::where('curriculum_id', $official->curriculum_id)->value('status'));
        $this->assertSame($original, CurriculumPublication::where('record_id', $id)->first()->toArray());
        $this->assertNotSame($original['subject_ids'], $official->subject_ids);
        $this->assertSame(900, DB::table('tbl_class_schedule')->value('subject_code'));
        $this->postJson($url, ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20'])->assertUnprocessable();
        $this->assertSame(2, Curriculum::count());
        $this->assertSame(0, \App\Models\Cais\CurriculumProposal::open()->count());
        $this->assertEqualsCanonicalizing([$id, $proposalId], app(\App\Services\Curriculum\Catalog\Snapshots::class)->all()->pluck('record_id')->all());
    }

    public function test_approving_a_legacy_draft_revision_replaces_its_catalog_entry_without_deleting_history(): void
    {
        $this->withCredentials();
        $chair = auth()->user();
        $oloi = \App\Models\User::factory()->create();
        $oloi->assignRole('OLOI Approver');
        $id = $this->record('legacy-draft', [
            'approval_status' => 'draft', 'effective_year' => null, 'college_id' => 'agriculture',
            'review_notes' => [], 'semester_totals' => [],
            'subjects' => [[
                'code' => 'TEST 1100', 'title' => 'Legacy subject', 'units' => '3',
                'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => 'None',
                'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
                'elective_group' => '', 'source_page' => null,
            ]],
        ]);
        app(Publisher::class)->publish($this->fixture($id), retainRemoved: true);
        $original = CurriculumPublication::where('record_id', $id)->firstOrFail()->toArray();
        $page = $this->get('/curricula/'.$id.'/edit')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $proposalId = $this->postJson('/curricula/'.$id.'/revisions', [
            'draftToken' => $page->viewData('draftToken'), 'title' => 'Corrected legacy curriculum',
            'effectiveYear' => '', 'rows' => $page->viewData('revision')['subjects'], 'reviewed' => true,
        ])->assertOk()->json('data.id');
        $snapshots = app(\App\Services\Curriculum\Catalog\Snapshots::class);
        $this->assertEqualsCanonicalizing([$id, $proposalId], $snapshots->all()->pluck('record_id')->all());
        $url = '/curricula/'.$proposalId.'/approval';
        $this->post($url, ['action' => 'submit', 'confirmed' => true])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertCount(2, $snapshots->all());
        $this->actingAs($oloi)->post($url, ['action' => 'approve', 'ched_noted_on' => '2026-11-20', 'confirmed' => true])->assertRedirect()->assertSessionHasNoErrors();

        $official = CurriculumPublication::where('record_id', $proposalId)->firstOrFail();
        $this->assertSame(1, $official->record()['version']);
        $this->assertSame([$proposalId], $snapshots->active($snapshots->all())->pluck('record_id')->all());
        $this->assertSame($original, CurriculumPublication::where('record_id', $id)->firstOrFail()->toArray());
        $this->assertSame(900, DB::table('tbl_class_schedule')->value('subject_code'));
        $this->assertDatabaseHas('tbl_subjects', ['id' => $original['subject_ids'][0]]);
        $this->actingAs($chair)->get('/curricula/'.$id.'/edit')->assertNotFound();
        $this->postJson('/curricula/'.$id.'/approval', ['action' => 'submit', 'confirmed' => true])->assertNotFound();
        $catalog = app(\App\Services\Curriculum\Catalog\CatalogRepository::class)->load();
        $this->assertSame([$proposalId], array_column($catalog['curricula'], 'id'));
        $this->assertSame([$proposalId], array_values(array_unique(array_column($catalog['subjects'], 'curriculum_id'))));

        // The same program/name/version in an independent series remains a separate draft.
        $independent = $this->record('independent-draft', [
            'approval_status' => 'draft', 'effective_year' => null, 'college_id' => 'agriculture',
            'review_notes' => [], 'semester_totals' => [], 'label' => 'Corrected legacy curriculum',
        ]);
        app(Publisher::class)->publish($this->fixture($independent), retainRemoved: true);
        $this->assertEqualsCanonicalizing([$proposalId, $independent], $snapshots->active($snapshots->all())->pluck('record_id')->all());
    }

    public function test_map_only_revisions_keep_approved_history_and_validate_the_legend_before_submission(): void
    {
        $this->withCredentials();
        $subjectId = (string) \Illuminate\Support\Str::uuid();
        $outcomes = $this->outcomes();
        foreach ($outcomes as &$rows) {
            $rows[0]['id'] = (string) \Illuminate\Support\Str::uuid();
        }
        unset($rows);
        $legendId = (string) \Illuminate\Support\Str::uuid();
        $groupId = (string) \Illuminate\Support\Str::uuid();
        $map = ['number' => '3.4', 'title' => 'Original curriculum map',
            'legend' => [['id' => $legendId, 'code' => 'R', 'description' => 'Reviewed']],
            'groups' => [['id' => $groupId, 'number' => 'A.', 'title' => 'General Education', 'parent_id' => null]],
            'rows' => [['subject_key' => $subjectId, 'group_id' => $groupId, 'cells' => [$outcomes['all_programs'][0]['id'] => $legendId]]]];
        $id = $this->record('map-revision', ['college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => [],
            'program_outcomes' => $outcomes, 'curriculum_map' => $map,
            'subjects' => [['row_key' => $subjectId, 'prerequisite_subjects' => [], 'prerequisite_text' => 'None',
                'code' => 'TEST 101', 'title' => 'Mapped subject', 'units' => '3', 'lecture_units' => '3', 'laboratory_units' => '0',
                'prerequisites' => 'None', 'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
                'elective_group' => '', 'source_page' => null]]]);
        app(Publisher::class)->publish($this->fixture($id));
        $original = CurriculumPublication::where('record_id', $id)->firstOrFail()->toArray();
        $editor = \App\Models\User::factory()->create();
        $editor->assignRole('Department Chair');
        $editor->givePermissionTo(\App\Models\Permission::findOrCreate('curricula.revise-approved', 'web'));
        $editor->givePermissionTo(\App\Models\Permission::findOrCreate('curricula.view-approved', 'web'));
        $page = $this->actingAs($editor)->get('/curricula/'.$id.'/edit')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $map['title'] = 'Revised curriculum map';
        $proposalId = $this->postJson('/curricula/'.$id.'/revisions', [
            'draftToken' => $page->viewData('draftToken'), 'title' => $original['source_record']['label'],
            'effectiveYear' => $original['source_record']['effective_year'], 'rows' => $page->viewData('revision')['subjects'],
            'reviewed' => true, 'curriculumMap' => $map,
        ])->assertOk()->json('data.id');
        $proposal = \App\Models\Cais\CurriculumProposal::where('record_id', $proposalId)->firstOrFail();
        $this->assertSame($map, $proposal->record()['curriculum_map']);
        $this->assertEquals($outcomes, $proposal->record()['program_outcomes']);
        $this->assertSame($original, CurriculumPublication::where('record_id', $id)->firstOrFail()->toArray());
        $snapshot = $proposal->record();
        $invalid = $snapshot;
        $invalid['curriculum_map']['rows'][0]['cells'][$outcomes['all_programs'][0]['id']] = (string) \Illuminate\Support\Str::uuid();
        $proposal->update(['source_record' => $invalid]);
        $url = '/curricula/'.$proposalId.'/approval';
        $this->postJson($url, ['action' => 'submit', 'confirmed' => true])->assertUnprocessable();
        $this->assertSame('draft', $proposal->fresh()->record()['approval_status']);
        $proposal->update(['source_record' => $snapshot]);
        $this->post($url, ['action' => 'submit', 'confirmed' => true])->assertRedirect()->assertSessionHasNoErrors();
        $oloi = \App\Models\User::factory()->create();
        $oloi->assignRole('OLOI Approver');
        $this->actingAs($oloi)->post($url, ['action' => 'approve', 'ched_noted_on' => '2026-11-20', 'confirmed' => true])->assertRedirect()->assertSessionHasNoErrors();
        $approved = CurriculumPublication::where('record_id', $proposalId)->firstOrFail();
        $this->assertEquals($map, $approved->record()['curriculum_map']);
        $this->assertSame(2, $approved->record()['version']);
        $this->assertSame($original, CurriculumPublication::where('record_id', $id)->firstOrFail()->toArray());
        $this->assertSame(900, DB::table('tbl_class_schedule')->value('subject_code'));
    }

    public function test_unfinished_pdf_proposal_retains_source_and_failed_approval_rolls_back(): void
    {
        $this->withCredentials();
        $chair = auth()->user();
        $oloi = \App\Models\User::factory()->create();
        $oloi->assignRole('OLOI Approver');
        $fixture = $this->record('pdf-proposal-fixture');
        $row = $this->fixture($fixture)['subjects'][0];
        $row = [...$row, 'source_page' => 1, 'lecture_units' => '3', 'laboratory_units' => '0'];
        $this->mock(\App\Services\Curriculum\Import\ProgramOfStudyExtractor::class)->shouldReceive('extract')->once()->andReturn([
            'pages' => [1], 'page_count' => 1, 'subjects' => [$row], 'source_rows' => [], 'review_notes' => [], 'semester_totals' => [],
        ]);
        $owner = hash('sha256', session()->getId());
        $preview = app(\App\Services\Curriculum\Import\ImportStore::class)->preview(
            \Illuminate\Http\UploadedFile::fake()->createWithContent('Bachelor_of_Science_in_Agriculture.pdf', '%PDF-1.4 original-source'),
            ['program' => self::PROGRAM, 'title' => 'PDF proposal'],
            $owner,
        );
        $rows = $preview['subjects'];
        $rows[0]['title'] = '';
        $this->withCookie(config('session.cookie'), session()->getId());
        $id = $this->postJson('/curricula/imports', ['draftToken' => $preview['token'], 'rows' => $rows, 'unfinished' => true])
            ->assertOk()->json('data.id');
        $this->assertSame(0, Curriculum::count());
        $this->assertFalse(\App\Models\Cais\CurriculumProposal::first()->record()['reviewed']);
        $url = '/curricula/'.$id.'/approval';
        $this->postJson($url, ['confirmed' => true, 'action' => 'submit'])->assertUnprocessable();
        $page = $this->get('/curricula/'.$id.'/edit')->assertOk();
        $record = $page->viewData('revision');
        $record['subjects'][0]['title'] = 'Completed PDF subject';
        $this->postJson('/curricula/'.$id.'/revisions', [
            'draftToken' => $page->viewData('draftToken'), 'rows' => $record['subjects'], 'reviewed' => true,
            'title' => $record['label'], 'expectedRevision' => $record['edit_count'],
            'programOutcomes' => $this->outcomes(),
            'programObjectives' => $this->objectives(),
        ])->assertOk()->assertJsonPath('data.id', $id);
        $this->post($url, ['confirmed' => true, 'action' => 'submit'])->assertRedirect();
        $this->actingAs($oloi);
        Subject::creating(fn () => throw new \RuntimeException('Simulated approval failure'));
        try {
            app(\App\Services\Curriculum\Approval\ApprovalService::class)->transition($oloi, $id, 'approve', 'Approved note', '2026-11-20');
            $this->fail('Approval should fail when publishing fails.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated approval failure', $exception->getMessage());
        } finally {
            Subject::flushEventListeners();
        }
        $this->assertSame(0, CurriculumPublication::count());
        $this->assertSame(0, Curriculum::count());
        $this->assertSame(0, CurriculumVersion::count());
        $this->assertSame('submitted', \App\Models\Cais\CurriculumProposal::first()->record()['approval_status']);
        $this->post($url, ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20'])->assertRedirect();
        $this->assertSame(1, CurriculumVersion::first()->version_number);
        $this->assertSame(1, CurriculumVersion::first()->status);
        $this->assertSame('%PDF-1.4 original-source', Storage::disk('local')->get('curriculum-imports/sources/'.$id.'.pdf'));
        $official = CurriculumPublication::first()->record();
        $this->assertSame('Completed PDF subject', $official['subjects'][0]['title']);
        $this->assertSame('Source  title', $official['extraction']['subjects'][0]['title']);
    }

    public function test_publication_is_inactive_idempotent_preserves_source_and_existing_schedules(): void
    {
        $id = $this->record();
        $publisher = app(Publisher::class);
        $publisher->plan($this->fixture($id));
        $this->assertSame(0, Curriculum::query()->count());
        $curriculumId = $publisher->publish($this->fixture($id));
        $this->assertSame($curriculumId, $publisher->publish($this->fixture($id)));
        $this->assertSame(1, Curriculum::query()->count());
        $this->assertSame(0, CurriculumVersion::query()->first()->status);
        $this->assertNotNull(Curriculum::query()->first()->approved_date);
        $published = CurriculumPublication::query()->first();
        $this->assertSame('-', $published->record()['subjects'][0]['laboratory_units']);
        $this->assertSame('', $published->record()['subjects'][0]['lecture_units']);
        $this->assertSame('Source  title', $published->curriculum->subjects->first()->description);
        $this->assertSame($published->subject_ids[0], $published->curriculum->subjects->first()->id);
        $this->assertSame(900, DB::table('tbl_class_schedule')->value('subject_code'));
        $this->assertSame('schedule-old', Subject::query()->findOrFail(900)->sched_id);
        $this->assertSame([], Storage::disk('local')->files('curriculum-imports/records'));
        $other = $publisher->publish($this->fixture($this->record('two')));
        $this->assertNotSame($curriculumId, $other);
        $this->assertSame([1, 1], CurriculumVersion::query()->pluck('version_number')->all());
    }

    public function test_missing_mapping_and_disabled_publication_do_not_write(): void
    {
        $publisher = app(Publisher::class);
        $record = $this->fixture($this->record());
        config(['curriculum_publication.programs' => []]);
        $this->assertPublicationRejected(fn () => $publisher->plan($record));
        config(['curriculum_publication.enabled' => false]);
        $this->assertPublicationRejected(fn () => $publisher->publish($record));
        $this->assertSame(0, Curriculum::query()->count());
    }

    private function assertPublicationRejected(\Closure $publish): void
    {
        try {
            $publish();
            $this->fail('Publication should have been rejected.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_changed_published_record_is_rejected_without_overwriting_subjects(): void
    {
        $publisher = app(Publisher::class);
        $id = $this->record();
        $publisher->publish($this->fixture($id));
        $this->record('one', ['label' => 'Changed']);
        try {
            $publisher->publish($this->fixture($id));
            $this->fail('Changed content must not silently replace published history.');
        } catch (ValidationException) {
            $this->assertSame('Reviewed curriculum', Curriculum::query()->first()->code);
            $this->assertSame(2, Subject::query()->count());
        }
    }

    public function test_failed_subject_insert_rolls_back_all_new_database_records(): void
    {
        Subject::creating(fn () => throw new \RuntimeException('Simulated write failure'));
        try {
            app(Publisher::class)->publish($this->fixture($this->record()));
            $this->fail('Simulated failure should propagate.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated write failure', $exception->getMessage());
            $this->assertSame(0, Curriculum::query()->count());
            $this->assertSame(0, CurriculumVersion::query()->count());
            $this->assertSame(0, CurriculumPublication::query()->count());
        } finally {
            Subject::flushEventListeners();
        }
    }

    public function test_unknown_effectivity_and_removed_records_are_not_published(): void
    {
        foreach ([['removed_at' => '2026-10-19']] as $index => $changes) {
            $record = $this->fixture($this->record((string) $index, $changes));
            $this->assertPublicationRejected(fn () => app(Publisher::class)->publish($record));
        }
        $this->assertSame(0, Curriculum::query()->count());
        $this->assertSame('publication_test', (new Program())->getConnectionName());
    }

    public function test_database_catalog_lists_publications_and_withdrawal_retains_subjects(): void
    {
        $id = $this->record('catalog', ['effective_year' => null, 'college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => []]);
        app(Publisher::class)->publish($this->fixture($id));
        $catalog = app(\App\Services\Curriculum\Catalog\CatalogRepository::class)->load();
        $this->assertCount(1, $catalog['curricula']);
        $this->assertNull($catalog['curricula'][0]['effective_year']);
        app(\App\Services\Curriculum\Revision\RemovalService::class)->remove($id);
        app(\App\Services\Curriculum\Revision\RemovalService::class)->remove($id);
        $this->assertCount(0, app(\App\Services\Curriculum\Catalog\CatalogRepository::class)->load()['curricula']);
        $this->assertSame(2, Subject::query()->count());
        $this->assertNotNull(CurriculumPublication::query()->first()->removed_at);
    }

    public function test_browser_manual_save_stages_a_proposal_until_oloi_approval(): void
    {
        $this->withCredentials();
        $page = $this->get('/curricula/create')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $fixture = $this->record('http');
        $row = $this->fixture($fixture)['subjects'][0];
        $row['lecture_units'] = '3';
        $row['laboratory_units'] = '0';
        $row['code'] = 'GEELC 1';
        $response = $this->postJson('/curricula/manual', [
            'draftToken' => $page->viewData('draftToken'), 'program' => self::PROGRAM,
            'major' => '', 'title' => 'Database save', 'effectiveYear' => '',
            'sourceReference' => '', 'rows' => [$row], 'reviewed' => true,
            'programOutcomes' => $this->outcomes(),
            'programObjectives' => $this->objectives(),
        ])->assertSuccessful();
        $id = $response->json('data.id');
        $proposal = \App\Models\Cais\CurriculumProposal::where('record_id', $id)->firstOrFail();
        $this->assertNull($proposal->record()['version']);
        $this->assertSame('draft', $proposal->record()['approval_status']);
        $this->assertSame(0, CurriculumPublication::count());
        $this->assertSame(0, Curriculum::count());
        $this->assertSame(0, CurriculumVersion::count());
        $this->assertSame(1, Subject::count());
        $this->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'submit'])->assertRedirect();
        $this->get('/curricula/'.$id.'/edit')->assertForbidden();
        $oloi = \App\Models\User::factory()->create();
        $oloi->assignRole('OLOI Approver');
        $this->actingAs($oloi)->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20'])->assertRedirect();
        $this->assertSame(1, CurriculumVersion::first()->version_number);
        $this->assertSame('Database save', Curriculum::first()->code);
        $this->assertSame('GEELC 1', Subject::where('curriculum_id', Curriculum::first()->id)->value('code'));
        $this->assertSame(1, CurriculumVersion::first()->status);
        $this->assertSame(900, DB::table('tbl_class_schedule')->value('subject_code'));
        $this->postJson('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20'])->assertUnprocessable();
        $this->assertSame(1, CurriculumVersion::first()->status);
        $this->assertSame(1, Curriculum::count());
    }

    /** A manual proposal saved through the browser flow by the default Chair and submitted to OLOI. */
    private function submittedProposal(): string
    {
        $this->withCredentials();
        $page = $this->get('/curricula/create')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $row = $this->fixture($this->record('ched-stage'))['subjects'][0];
        $row['lecture_units'] = '3';
        $row['laboratory_units'] = '0';
        $id = $this->postJson('/curricula/manual', [
            'draftToken' => $page->viewData('draftToken'), 'program' => self::PROGRAM,
            'major' => '', 'title' => 'CHED stage', 'effectiveYear' => '2024-2025',
            'sourceReference' => '', 'rows' => [$row], 'reviewed' => true,
            'programOutcomes' => $this->outcomes(),
            'programObjectives' => $this->objectives(),
        ])->assertSuccessful()->json('data.id');
        $this->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'submit'])->assertRedirect();

        return $id;
    }

    private function userWithRole(string $role): \App\Models\User
    {
        $user = \App\Models\User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function proposalRecord(string $id): array
    {
        return \App\Models\Cais\CurriculumProposal::where('record_id', $id)->firstOrFail()->record();
    }

    public function test_approval_by_oloi_waits_for_ched_and_only_ched_approval_creates_the_version(): void
    {
        $id = $this->submittedProposal();
        $chair = auth()->user();
        $url = '/curricula/'.$id.'/approval';
        $this->postJson($url, ['confirmed' => true, 'action' => 'approve-oloi'])->assertForbidden();

        $oloi = $this->userWithRole('OLOI Approver');
        $this->actingAs($oloi)->post($url, ['confirmed' => true, 'action' => 'approve-oloi', 'remarks' => 'Sent to CHED.'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $record = $this->proposalRecord($id);
        $this->assertSame(\App\Services\Curriculum\Approval\ApprovalStatus::AWAITING_CHED, $record['approval_status']);
        $this->assertTrue($record['is_proposal']);
        $this->assertNull($record['version']);
        $this->assertSame('Sent to CHED.', $record['approval_remarks']);
        $this->assertSame(0, CurriculumPublication::count());
        $this->assertSame(0, CurriculumVersion::count());
        $this->get('/?curriculum='.$id.'&scope=all')->assertOk()
            ->assertSee('Waiting for CHED')->assertSee('Approved by CHED')
            ->assertSee('Return for corrections in accordance with CHED')
            ->assertDontSee('Return for draft corrections')->assertDontSee('Download Program of Study');
        $this->get('/curricula/approvals?status=awaiting_ched')->assertOk()
            ->assertSee($id)->assertSee('Approved by OLOI, waiting for CHED approval');

        // Locked while waiting: no edits, no downloads, and only the moves allowed from this stage.
        $this->actingAs($chair)->get('/curricula/'.$id.'/edit')->assertForbidden();
        $this->get('/curricula/'.$id.'/download')->assertForbidden();
        $this->postJson($url, ['confirmed' => true, 'action' => 'submit'])->assertUnprocessable();
        $before = $this->proposalRecord($id);
        $this->actingAs($oloi)->postJson($url, ['confirmed' => true, 'action' => 'approve-oloi'])->assertUnprocessable();
        $this->postJson($url, ['confirmed' => true, 'action' => 'return-draft', 'remarks' => 'Not allowed here.'])->assertUnprocessable();
        $this->assertSame($before, $this->proposalRecord($id));

        $this->post($url, ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20'])->assertRedirect()->assertSessionHasNoErrors();
        $official = CurriculumPublication::where('record_id', $id)->firstOrFail()->record();
        $this->assertSame(\App\Services\Curriculum\Approval\ApprovalStatus::APPROVED, $official['approval_status']);
        $this->assertSame(1, $official['version']);
        $this->assertSame(1, CurriculumVersion::firstOrFail()->version_number);
        $this->assertSame(['submitted', 'awaiting_ched', 'approved'], array_column($official['approval_history'], 'to'));
        $this->actingAs($chair)->get('/curricula/'.$id.'/download')->assertOk();
    }

    public function test_oloi_can_approve_with_ched_directly_from_for_approval(): void
    {
        $id = $this->submittedProposal();
        $this->actingAs($this->userWithRole('OLOI Approver'))
            ->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20'])->assertRedirect()->assertSessionHasNoErrors();
        $official = CurriculumPublication::where('record_id', $id)->firstOrFail()->record();
        $this->assertSame(['submitted', 'approved'], array_column($official['approval_history'], 'to'));
        $this->assertSame(1, $official['version']);
    }

    /** CAIS's usable flag (curriculum_versions.status) of a record's CAIS curriculum. */
    private function usableFlag(string $recordId): int
    {
        $curriculumId = CurriculumPublication::where('record_id', $recordId)->value('curriculum_id');

        return (int) CurriculumVersion::where('curriculum_id', $curriculumId)->value('status');
    }

    public function test_ched_approval_makes_a_proposal_usable_and_waiting_for_ched_does_not(): void
    {
        $id = $this->submittedProposal();
        $url = '/curricula/'.$id.'/approval';
        $this->actingAs($this->userWithRole('OLOI Approver'))
            ->post($url, ['confirmed' => true, 'action' => 'approve-oloi'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(0, CurriculumVersion::where('status', 1)->count());

        $this->post($url, ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $this->usableFlag($id));
    }

    public function test_ched_approval_makes_an_older_publication_usable(): void
    {
        $this->withCredentials();
        $id = $this->record('older-usable', ['approval_status' => 'draft']);
        app(Publisher::class)->publish($this->fixture($id), retainRemoved: true);
        $this->assertSame(0, $this->usableFlag($id));
        $url = '/curricula/'.$id.'/approval';
        $this->post($url, ['confirmed' => true, 'action' => 'submit'])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($this->userWithRole('OLOI Approver'))
            ->post($url, ['confirmed' => true, 'action' => 'approve-oloi'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(0, $this->usableFlag($id));
        $this->post($url, ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $this->usableFlag($id));
    }

    public function test_publishing_a_major_curriculum_saves_its_major_on_the_version_row(): void
    {
        DB::table('tbl_major')->insert(['major_id' => 77, 'course_id' => 10]);
        config(['curriculum_publication.programs.bachelor-of-science-in-biology-microbiology' => ['course_id' => 10, 'major_id' => 77]]);
        $majorRecord = $this->record('major-version', ['program_id' => 'bachelor-of-science-in-biology-microbiology']);
        $noMajorRecord = $this->record('no-major-version');

        $withMajor = app(Publisher::class)->publish($this->fixture($majorRecord));
        $withoutMajor = app(Publisher::class)->publish($this->fixture($noMajorRecord));

        $this->assertSame(77, (int) CurriculumVersion::where('curriculum_id', $withMajor)->value('major_id'));
        $this->assertNull(CurriculumVersion::where('curriculum_id', $withoutMajor)->value('major_id'));
    }

    public function test_approving_a_new_version_keeps_the_earlier_version_usable(): void
    {
        $this->withCredentials();
        $oloi = $this->userWithRole('OLOI Approver');
        $editor = $this->userWithRole('Department Chair');
        $editor->givePermissionTo(\App\Models\Permission::findOrCreate('curricula.revise-approved', 'web'));
        $editor->givePermissionTo(\App\Models\Permission::findOrCreate('curricula.view-approved', 'web'));
        $id = $this->record('earlier-stays-usable', [
            'approval_status' => 'draft', 'college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => [],
            'subjects' => [[
                'code' => 'TEST 1100', 'title' => 'Original', 'units' => '3',
                'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => 'None',
                'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
                'elective_group' => '', 'source_page' => null,
            ]],
        ]);
        app(Publisher::class)->publish($this->fixture($id), retainRemoved: true);
        $this->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'submit'])->assertRedirect();
        $this->actingAs($oloi)->post('/curricula/'.$id.'/approval', [
            'confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $this->usableFlag($id));

        $page = $this->actingAs($editor)->get('/curricula/'.$id.'/edit')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $proposalId = $this->postJson('/curricula/'.$id.'/revisions', [
            'draftToken' => $page->viewData('draftToken'), 'title' => 'Second version',
            'effectiveYear' => '2024-2025', 'rows' => $page->viewData('revision')['subjects'], 'reviewed' => true,
        ])->assertOk()->json('data.id');
        $url = '/curricula/'.$proposalId.'/approval';
        $this->post($url, ['confirmed' => true, 'action' => 'submit'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($oloi)->post($url, ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-21'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(2, CurriculumPublication::where('record_id', $proposalId)->firstOrFail()->record()['version']);
        $this->assertSame(1, $this->usableFlag($proposalId));
        $this->assertSame(1, $this->usableFlag($id));
    }

    public function test_ched_approval_needs_the_date_ched_noted_the_contents(): void
    {
        $id = $this->submittedProposal();
        $url = '/curricula/'.$id.'/approval';
        $this->actingAs($this->userWithRole('OLOI Approver'))
            ->post($url, ['confirmed' => true, 'action' => 'approve-oloi'])->assertRedirect()->assertSessionHasNoErrors();

        $this->post($url, ['confirmed' => true, 'action' => 'approve'])
            ->assertSessionHasErrors(['ched_noted_on' => 'Enter the date CHED noted the contents.']);
        $this->post($url, ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => now()->addDay()->toDateString()])
            ->assertSessionHasErrors(['ched_noted_on' => 'The CHED date cannot be in the future.']);
        $this->assertSame('awaiting_ched', $this->proposalRecord($id)['approval_status']);
        $this->assertSame(0, CurriculumPublication::count());

        $this->post($url, ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('2026-11-20', OadDetail::where('record_id', $id)->firstOrFail()->ched_noted_on?->format('Y-m-d'));
        $official = CurriculumPublication::where('record_id', $id)->firstOrFail()->record();
        $this->assertSame('approved', $official['approval_status']);
        $this->assertArrayNotHasKey('ched_noted_on', $official, 'The date stays out of the hashed snapshot.');
    }

    public function test_direct_approval_from_for_approval_also_needs_the_date(): void
    {
        $id = $this->submittedProposal();
        $url = '/curricula/'.$id.'/approval';
        $this->actingAs($this->userWithRole('OLOI Approver'))
            ->post($url, ['confirmed' => true, 'action' => 'approve'])->assertSessionHasErrors('ched_noted_on');
        $this->assertSame('submitted', $this->proposalRecord($id)['approval_status']);

        $this->post($url, ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('2026-11-20', OadDetail::where('record_id', $id)->firstOrFail()->ched_noted_on?->format('Y-m-d'));
    }

    public function test_approve_oloi_and_returns_do_not_need_the_date(): void
    {
        $id = $this->submittedProposal();
        $chair = auth()->user();
        $oloi = $this->userWithRole('OLOI Approver');
        $url = '/curricula/'.$id.'/approval';
        $this->actingAs($oloi)->post($url, ['confirmed' => true, 'action' => 'return-draft', 'remarks' => 'Fix the units.'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->changeSavedRecord($id, ['edit_count' => $this->proposalRecord($id)['edit_count'] + 1]);
        $this->actingAs($chair)->post($url, ['confirmed' => true, 'action' => 'submit'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($oloi)->post($url, ['confirmed' => true, 'action' => 'approve-oloi'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, ['confirmed' => true, 'action' => 'return-ched', 'remarks' => 'CHED asks for changes.'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('returned', $this->proposalRecord($id)['approval_status']);
        $this->assertSame(0, OadDetail::count());
    }

    public function test_bor_saved_while_waiting_for_ched_stays_with_the_approved_version(): void
    {
        $id = $this->submittedProposal();
        $oloi = $this->userWithRole('OLOI Approver');
        $url = '/curricula/'.$id.'/approval';
        $this->actingAs($oloi)->post($url, ['confirmed' => true, 'action' => 'approve-oloi'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->userWithRole('OAD Admin'))->put('/curricula/'.$id.'/oad-details', ['bor_resolution' => '43-2024'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($oloi)->post($url, ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(1, OadDetail::count());
        $detail = OadDetail::firstOrFail();
        $this->assertSame([$id, '43-2024', '2026-11-20'], [$detail->record_id, $detail->bor_resolution, $detail->ched_noted_on?->format('Y-m-d')]);
        $this->assertTrue(CurriculumPublication::where('record_id', $id)->exists());
    }

    public function test_returns_keep_their_reason_until_the_curriculum_moves_on(): void
    {
        $id = $this->submittedProposal();
        $chair = auth()->user();
        $oloi = $this->userWithRole('OLOI Approver');
        $url = '/curricula/'.$id.'/approval';
        $this->actingAs($oloi)->postJson($url, ['confirmed' => true, 'action' => 'return-draft'])
            ->assertUnprocessable()->assertJsonValidationErrors('remarks');
        // The old single "return" is no longer a curriculum action (program requests still use it).
        $this->postJson($url, ['confirmed' => true, 'action' => 'return', 'remarks' => 'Old button.'])
            ->assertUnprocessable()->assertJsonValidationErrors('action');

        $this->post($url, ['confirmed' => true, 'action' => 'return-draft', 'remarks' => 'Fix the units.'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $record = $this->proposalRecord($id);
        $this->assertSame('returned', $record['approval_status']);
        $this->assertSame('draft_corrections', $record['return_reason']);
        $this->assertSame('draft_corrections', end($record['approval_history'])['return_reason']);
        $this->get('/?curriculum='.$id.'&scope=all')->assertOk()->assertSee('Returned for draft corrections by OLOI.');
        $this->get('/curricula/approvals?status=returned')->assertOk()->assertSee('Returned for draft corrections');

        // The Chair saves corrections (simulated) and resubmits: the reason no longer applies.
        $this->changeSavedRecord($id, ['edit_count' => $record['edit_count'] + 1]);
        $this->actingAs($chair)->post($url, ['confirmed' => true, 'action' => 'submit'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('return_reason', $this->proposalRecord($id));
        $this->assertArrayNotHasKey('return_reason', end($this->proposalRecord($id)['approval_history']));

        // CHED asks for corrections after OLOI's approval.
        $this->actingAs($oloi)->post($url, ['confirmed' => true, 'action' => 'approve-oloi'])->assertRedirect();
        $this->post($url, ['confirmed' => true, 'action' => 'return-ched', 'remarks' => 'CHED: add the PE units.'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $record = $this->proposalRecord($id);
        $this->assertSame('ched_corrections', $record['return_reason']);
        $this->actingAs($chair)->get('/?curriculum='.$id.'&scope=all')->assertOk()
            ->assertSee('Returned for corrections in accordance with CHED by OLOI.')->assertSee('CHED: add the PE units.');

        // An Admin reset to draft clears the reason too.
        $admin = $this->userWithRole('OAD Admin');
        $this->actingAs($admin)->postJson('/curricula/'.$id.'/review-management', [
            'action' => 'reset-status', 'confirmed' => true,
            'review_token' => \App\Services\Curriculum\Approval\ReviewManagement::token($record),
        ])->assertOk();
        $this->assertSame('draft', $this->proposalRecord($id)['approval_status']);
        $this->assertArrayNotHasKey('return_reason', $this->proposalRecord($id));
    }

    public function test_withdrawn_pdf_can_be_reimported_without_overwriting_archive(): void
    {
        $fixture = $this->record('fixture');
        $row = $this->fixture($fixture)['subjects'][0];
        $row['source_page'] = 1;
        $row['lecture_units'] = '3';
        $row['laboratory_units'] = '0';
        $this->mock(\App\Services\Curriculum\Import\ProgramOfStudyExtractor::class)->shouldReceive('extract')->times(3)->andReturn([
            'pages' => [1], 'page_count' => 1, 'subjects' => [$row], 'source_rows' => [], 'review_notes' => [], 'semester_totals' => [],
        ]);
        // Built after the mock: services receive their helpers (here the PDF reader) when they are created.
        $store = app(\App\Services\Curriculum\Import\ImportStore::class);
        $pdf = fn () => \Illuminate\Http\UploadedFile::fake()->createWithContent('Bachelor_of_Science_in_Agriculture.pdf', '%PDF-1.4 same-content');
        $metadata = ['program' => self::PROGRAM, 'title' => 'Repeat PDF', 'effectiveYear' => '2024-2025'];
        $first = $store->preview($pdf(), $metadata, 'owner');
        $old = $store->save($first['token'], 'owner', $first['subjects']);
        $approved = ['approval_status' => 'approved', 'version' => 1, 'is_proposal' => false];
        app(Publisher::class)->publish([...$this->savedRecord($old), ...$approved]);
        app(\App\Services\Curriculum\Revision\RemovalService::class)->remove($old);
        $archive = $this->savedRecord($old);
        $next = $store->preview($pdf(), $metadata, 'owner');
        $parallel = $store->preview($pdf(), $metadata, 'another-owner');
        $new = $store->save($next['token'], 'owner', $next['subjects']);
        $this->assertNotSame($old, $new);
        $this->assertSame($new, $store->draft($parallel['token'], 'another-owner')['id']);
        $this->assertSame($new, $store->save($next['token'], 'owner', $next['subjects']));
        app(Publisher::class)->publish([...$this->savedRecord($new), ...$approved]);
        $this->assertSame($archive, $this->savedRecord($old));
        $this->assertSame(2, CurriculumPublication::query()->count());
        $this->assertSame(1, CurriculumPublication::query()->whereNull('removed_at')->count());
        $this->expectException(ValidationException::class);
        $store->preview($pdf(), $metadata, 'owner');
    }

    public function test_fractional_units_and_unrelated_majors_are_rejected(): void
    {
        $record = $this->fixture($this->record());
        $record['subjects'][0]['units'] = 2.5;
        $this->assertPublicationRejected(fn () => app(Publisher::class)->publish($record));
        $specialization = collect(app(\App\Services\Curriculum\Reference\ProgramManifest::class)->reference()['programs'])
            ->first(fn ($entry) => $entry['major_name'] !== null);
        config(['curriculum_publication.programs.'.$specialization['id'] => ['course_id' => 10, 'major_id' => 20]]);
        DB::table('tbl_major')->insert(['major_id' => 20, 'course_id' => 99]);
        $record = $this->fixture($this->record('specialization', ['program_id' => $specialization['id']]));
        $this->assertPublicationRejected(fn () => app(Publisher::class)->publish($record));
        $this->assertSame(0, Curriculum::query()->count());
    }

    public function test_retained_file_without_publication_does_not_block_reimport(): void
    {
        $fixture = $this->record('orphan-row');
        $row = $this->fixture($fixture)['subjects'][0];
        $row['source_page'] = 1;
        $row['lecture_units'] = '3';
        $row['laboratory_units'] = '0';
        $contents = '%PDF-1.4 orphan';
        $id = 'import-'.hash('sha256', self::PROGRAM.'|'.hash('sha256', $contents));
        $path = 'curriculum-imports/records/'.$id.'.json';
        Storage::disk('local')->put($path, '{"removed_at":null}');
        $this->mock(\App\Services\Curriculum\Import\ProgramOfStudyExtractor::class)->shouldReceive('extract')->once()->andReturn([
            'pages' => [1], 'page_count' => 1, 'subjects' => [$row], 'source_rows' => [], 'review_notes' => [], 'semester_totals' => [],
        ]);
        $store = app(\App\Services\Curriculum\Import\ImportStore::class);
        $preview = $store->preview(
            \Illuminate\Http\UploadedFile::fake()->createWithContent('Bachelor_of_Science_in_Agriculture.pdf', $contents),
            ['program' => self::PROGRAM, 'title' => 'Reimport'],
            'owner'
        );
        $new = $store->save($preview['token'], 'owner', $preview['subjects']);
        $this->assertNotSame($id, $new);
        $this->assertSame('{"removed_at":null}', Storage::disk('local')->get($path));
    }

    public function test_pdf_publication_checks_source_and_retains_original_file(): void
    {
        $manualId = $this->record();
        $record = $this->fixture($manualId);
        $id = 'import-'.hash('sha256', 'pdf');
        $record['id'] = $id;
        $record['subjects'][0]['source_page'] = 1;
        $pdfPath = 'curriculum-imports/sources/'.$id.'.pdf';
        $record['source'] = ['pdf_path' => $pdfPath, 'sha256' => hash('sha256', 'original-pdf'), 'pages' => [1]];
        // Without the retained PDF the checksum check fails; with it, publication succeeds.
        $this->assertPublicationRejected(fn () => app(Publisher::class)->publish($record));
        Storage::disk('local')->put($pdfPath, 'original-pdf');
        app(Publisher::class)->publish($record);
        $this->assertSame('original-pdf', Storage::disk('local')->get($pdfPath));
        $this->assertSameRecord($record, CurriculumPublication::query()->first()->record());
        auth()->user()->givePermissionTo(\App\Models\Permission::findOrCreate('curricula.revise-approved', 'web'));
        auth()->user()->givePermissionTo(\App\Models\Permission::findOrCreate('curricula.view-approved', 'web'));
        $owner = 'pdf-revision-owner';
        $token = app(\App\Services\Curriculum\Import\ManualDraftIdentity::class)->create($owner);
        $rows = $record['subjects'];
        $rows[0]['title'] = 'Edited PDF subject';
        $rows[0]['lecture_units'] = '3';
        $rows[0]['laboratory_units'] = '0';
        $rows[] = [...$rows[0], 'code' => 'NEW 1102', 'source_page' => null];
        $newId = app(\App\Services\Curriculum\Revision\RevisionService::class)->save(
            $id,
            new \App\Data\Curriculum\ChecklistSubmission($token, $owner, $rows, ['title' => $record['label'], 'effectiveYear' => '2024-2025'])
        );
        $revision = \App\Models\Cais\CurriculumProposal::where('record_id', $newId)->firstOrFail()->record();
        $this->assertSame($record['source'], $revision['source']);
        $this->assertNull($revision['version']);
        $this->assertSame('3', $revision['subjects'][0]['units']);
        $this->assertNull($revision['subjects'][1]['source_page']);
        $this->assertSame('original-pdf', Storage::disk('local')->get($pdfPath));
        $this->assertSameRecord($record, CurriculumPublication::query()->where('record_id', $id)->first()->record());
    }
}
