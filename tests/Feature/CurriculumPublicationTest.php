<?php

namespace Tests\Feature;

use App\Models\Cais\Curriculum;
use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\CurriculumVersion;
use App\Models\Cais\Program;
use App\Models\Cais\Subject;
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

    public function test_admin_deletes_parent_remarks_and_resets_approval_without_changing_versions_or_subjects(): void
    {
        config(['curriculum_publication.catalog' => true]);
        $first = $this->record('review-admin-first', ['college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => [],
            'approval_remarks' => 'Remove this remark.', 'approval_history' => [
                ['from' => 'submitted', 'to' => 'returned', 'remarks' => 'Retain this remark.', 'at' => '2026-11-01T00:00:00Z'],
                ['from' => 'submitted', 'to' => 'approved', 'remarks' => 'Remove this remark.', 'at' => '2026-11-02T00:00:00Z'],
            ]]);
        app(Publisher::class)->publish($first);
        $second = $this->record('review-admin-second', ['version' => 2, 'series_id' => $first, 'revision_of' => $first,
            'college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => []]);
        app(Publisher::class)->publish($second);
        $publication = CurriculumPublication::where('record_id', $first)->firstOrFail();
        $subjects = Subject::all()->toArray();
        $admin = \App\Models\User::factory()->create();
        $admin->assignRole('ADMIN');
        $this->actingAs($admin)->get('/?curriculum='.$second)->assertOk()->assertSee('Delete remark')->assertSee('Remove approval/status');
        $token = \App\Services\Curriculum\Approval\ReviewManagement::token($publication->source_record);
        $url = '/curricula/'.$first.'/review-management';
        $payload = ['action' => 'delete-remark', 'review_token' => $token, 'remark_key' => '1',
            'confirmed' => true, 'catalog_curriculum' => $second, 'return_filters' => ['college' => 'agriculture', 'scope' => 'all']];
        foreach (['Department Chair', 'OLOI'] as $role) {
            $user = \App\Models\User::factory()->create();
            $user->assignRole($role);
            $this->actingAs($user)->postJson($url, $payload)->assertForbidden();
        }
        $this->actingAs($admin)->postJson($url, [...$payload, 'confirmed' => false])->assertUnprocessable();
        $this->post($url, $payload)->assertStatus(303)->assertRedirect(route('curricula.index', [
            'college' => 'agriculture', 'scope' => 'all', 'curriculum' => $second,
        ], false));
        $saved = $publication->fresh()->source_record;
        $this->assertNull($saved['approval_remarks']);
        $this->assertNull($saved['approval_history'][1]['remarks']);
        $this->assertSame('approved', $saved['approval_history'][1]['to']);
        $this->assertSame('Retain this remark.', $saved['approval_history'][0]['remarks']);
        $this->get('/?curriculum='.$second)->assertOk()->assertDontSee('Remove this remark.')->assertSee('Retain this remark.');
        $this->postJson($url, $payload)->assertUnprocessable()->assertJsonValidationErrors('review_management');

        CurriculumVersion::where('curriculum_id', $publication->curriculum_id)->update(['status' => 1]);
        $this->postJson($url, ['action' => 'reset-status', 'review_token' => \App\Services\Curriculum\Approval\ReviewManagement::token($saved), 'confirmed' => true])->assertOk();
        $saved = $publication->fresh()->source_record;
        $this->assertSame('draft', $saved['approval_status']);
        $this->assertSame(1, $saved['version']);
        $this->assertSame('Retain this remark.', $saved['approval_history'][0]['remarks']);
        $this->assertNull($publication->fresh()->curriculum->approved_date);
        $this->assertSame(0, (int) CurriculumVersion::where('curriculum_id', $publication->curriculum_id)->value('status'));
        $this->assertSame($subjects, Subject::all()->toArray());
        $this->assertSame($first, app(\App\Services\Curriculum\Catalog\Snapshots::class)->find($first)->record_id);
        $this->get('/?curriculum='.$first)->assertOk()->assertSee('Draft')->assertDontSee('Edit curriculum');
        $this->get('/curricula/'.$first.'/download')->assertForbidden();
        $this->assertSame('approved', CurriculumPublication::where('record_id', $second)->firstOrFail()->source_record['approval_status']);
    }

    public function test_admin_resets_proposal_status_and_deletes_legacy_remarks_without_creating_publications(): void
    {
        config(['curriculum_publication.catalog' => true]);
        $admin = \App\Models\User::factory()->create();
        $admin->assignRole('ADMIN');
        $this->actingAs($admin);
        foreach (['submitted', 'returned'] as $status) {
            $id = 'manual-'.hash('sha256', 'review-'.$status);
            $record = ['id' => $id, 'version' => null, 'is_proposal' => true, 'approval_status' => $status,
                'approval_remarks' => 'Legacy remark', 'edit_count' => 4, 'returned_edit_count' => 4, 'subjects' => []];
            $proposal = \App\Models\Cais\CurriculumProposal::create(['record_id' => $id, 'course_id' => 10, 'open_series_id' => $id, 'source_record' => $record]);
            $url = '/curricula/'.$id.'/review-management';
            $this->postJson($url, ['action' => 'reset-status', 'confirmed' => true,
                'review_token' => \App\Services\Curriculum\Approval\ReviewManagement::token($record)])->assertOk();
            $record = $proposal->fresh()->source_record;
            $this->assertSame('draft', $record['approval_status']);
            $this->assertNull($record['version']);
            $this->assertSame(4, $record['edit_count']);
            $this->assertArrayNotHasKey('returned_edit_count', $record);
            $this->postJson($url, ['action' => 'delete-remark', 'remark_key' => 'current', 'confirmed' => true,
                'review_token' => \App\Services\Curriculum\Approval\ReviewManagement::token($record)])->assertOk();
            $this->assertSame([], app(\App\Services\Curriculum\Approval\Remarks::class)->collect($proposal->fresh()->source_record));
            $proposal->removed_at = now();
            $proposal->save();
            $this->postJson($url, ['action' => 'reset-status', 'confirmed' => true,
                'review_token' => \App\Services\Curriculum\Approval\ReviewManagement::token($proposal->fresh()->source_record)])->assertNotFound();
        }
        $this->assertSame(0, CurriculumPublication::count());
    }

    public function test_admin_can_reset_after_deleting_old_versions_and_next_approval_uses_the_reset_number(): void
    {
        config(['curriculum_publication.catalog' => true]);
        $first = $this->record('reset-first', ['college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => []]);
        app(Publisher::class)->publish($first);
        $second = $this->record('reset-second', ['version' => 2, 'series_id' => $first, 'revision_of' => $first]);
        app(Publisher::class)->publish($second);
        $third = $this->record('reset-third', ['version' => 3, 'series_id' => $first, 'revision_of' => $second,
            'college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => []]);
        app(Publisher::class)->publish($third);
        $admin = \App\Models\User::factory()->create();
        $admin->assignRole('ADMIN');
        $this->actingAs($admin)->put('/curricula/'.$third.'/version', ['version' => 1, 'expected_version' => 3])
            ->assertSessionHasErrors('version');
        $this->deleteJson('/curricula/'.$first, ['scope' => 'selected', 'versions' => [$first, $second]])->assertOk();
        $archives = CurriculumPublication::whereNotNull('removed_at')->get()->toArray();
        $subjects = Subject::all()->toArray();
        $response = $this->post('/curricula/'.$third.'/version', ['_method' => 'PUT', 'version' => '1', 'expected_version' => '3'])
            ->assertStatus(303)->assertSessionHasNoErrors();
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('Version 1')->assertDontSee('Version 3');
        $publication = CurriculumPublication::where('record_id', $third)->firstOrFail();
        $this->assertSame(1, $publication->source_record['version']);
        $this->assertSame(1, (int) CurriculumVersion::where('curriculum_id', $publication->curriculum_id)->value('version_number'));
        $this->assertSame($archives, CurriculumPublication::whereNotNull('removed_at')->get()->toArray());
        $this->assertSame($subjects, Subject::all()->toArray());

        $id = 'manual-'.hash('sha256', 'after-reset');
        $record = [...$publication->source_record, 'id' => $id, 'version' => null, 'is_proposal' => true,
            'revision_of' => $third, 'base_version' => 1, 'approval_status' => 'submitted', 'reviewed' => true, 'edit_count' => 1];
        $record['subjects'][0]['lecture_units'] = '3';
        $record['subjects'][0]['laboratory_units'] = '0';
        \App\Models\Cais\CurriculumProposal::create([
            'record_id' => $id, 'course_id' => 10, 'open_series_id' => $first, 'source_record' => $record,
        ]);
        $oloi = \App\Models\User::factory()->create();
        $oloi->assignRole('OLOI');
        $this->actingAs($oloi)->post('/curricula/'.$id.'/approval', ['action' => 'approve', 'confirmed' => true])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, CurriculumPublication::where('record_id', $id)->firstOrFail()->source_record['version']);
        $this->assertSame($archives, CurriculumPublication::whereNotNull('removed_at')->get()->toArray());
    }

    public function test_admin_sets_and_resets_versions_without_editing_content_or_scheduling(): void
    {
        config(['curriculum_publication.catalog' => true]);
        $id = $this->record('admin-version', ['college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => []]);
        app(Publisher::class)->publish($id);
        $publication = CurriculumPublication::firstOrFail();
        $original = $publication->source_record;
        $subjects = Subject::all()->toArray();
        $admin = \App\Models\User::factory()->create();
        $admin->assignRole('ADMIN');
        $this->actingAs($admin)->get('/?curriculum='.$id)->assertOk()
            ->assertSee('Set or reset version number')->assertSee('Delete curriculum')->assertDontSee('Edit curriculum')
            ->assertViewHas('scope', 'all');
        $this->get('/curricula/'.$id.'/edit')->assertForbidden();
        $this->postJson('/curricula/'.$id.'/revisions', [])->assertForbidden();
        $url = '/curricula/'.$id.'/version';
        $this->putJson($url, ['version' => 7, 'expected_version' => 1])->assertOk();
        $this->assertSame(7, (int) CurriculumVersion::firstOrFail()->version_number);
        $updated = $publication->fresh()->source_record;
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
        foreach (['Department Chair', 'OLOI'] as $role) {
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
        config(['curriculum_publication.catalog' => true]);
        $id = $this->record('version-one');
        app(Publisher::class)->publish($id);
        $second = $this->record('version-two', ['version' => 2, 'series_id' => $id, 'revision_of' => $id]);
        app(Publisher::class)->publish($second);
        $admin = \App\Models\User::factory()->create();
        $admin->assignRole('ADMIN');
        $this->actingAs($admin)->putJson('/curricula/'.$second.'/version', ['version' => 1, 'expected_version' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('version');
        $proposalId = 'manual-'.hash('sha256', 'admin-delete-proposal');
        $proposal = \App\Models\Cais\CurriculumProposal::create([
            'record_id' => $proposalId, 'course_id' => 10, 'open_series_id' => $id,
            'source_record' => [...CurriculumPublication::where('record_id', $second)->firstOrFail()->source_record,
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
        config(['curriculum_publication.catalog' => true]);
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
        app(Publisher::class)->publish($id);
        $original = CurriculumPublication::firstOrFail()->source_record;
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
        $this->assertSame($objectives['sections'], $proposal->source_record['program_objectives']['sections']);
        $this->assertSame($outcomes[$first], $proposal->source_record['program_outcomes'][$first]);
        $this->assertSame($outcomes[$second], $proposal->source_record['program_outcomes'][$second]);
        $this->assertSame($original, CurriculumPublication::firstOrFail()->source_record);
        $this->assertSame(1, CurriculumVersion::count());
    }

    public function test_a_saved_proposal_with_an_unchecked_outcome_cannot_be_submitted(): void
    {
        config(['curriculum_publication.catalog' => true]);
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
        app(\App\Services\Curriculum\Draft\ProposalStore::class)->stage($id, auth()->user());
        $this->postJson('/curricula/'.$id.'/approval', ['action' => 'submit', 'confirmed' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('programOutcomes.ite_disciplines.0.peo_ids');
        $proposal = \App\Models\Cais\CurriculumProposal::where('record_id', $id)->firstOrFail();
        $this->assertSame('draft', $proposal->source_record['approval_status']);
        $this->assertSame(0, CurriculumVersion::count());
    }

    public function test_a_peo_only_edit_creates_a_revision_and_preserves_approved_objectives_and_relationships(): void
    {
        $this->withCredentials();
        config(['curriculum_publication.catalog' => true]);
        $id = $this->record('peo-only', [
            'college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => [],
            'subjects' => [[
                'code' => 'TEST 1100', 'title' => 'Original course', 'units' => '3',
                'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => 'None',
                'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
                'elective_group' => '', 'source_page' => null,
            ]],
        ]);
        app(Publisher::class)->publish($id);
        $original = CurriculumPublication::firstOrFail()->source_record;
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
        $this->assertSame($objectives, $proposal->source_record['program_objectives']);
        $this->assertSame($original['program_outcomes'], $proposal->source_record['program_outcomes']);
        $this->assertSame($original, CurriculumPublication::firstOrFail()->source_record);
        $this->assertSame(1, CurriculumVersion::count());
        $numberedObjectives = [...$objectives, 'number' => '3.1'];
        $this->postJson('/curricula/'.$proposalId.'/revisions', [
            'draftToken' => $page->viewData('draftToken'), 'title' => $original['label'],
            'effectiveYear' => $original['effective_year'], 'rows' => $proposal->source_record['subjects'],
            'expectedRevision' => $proposal->source_record['edit_count'], 'reviewed' => true,
            'programObjectives' => $numberedObjectives,
        ])->assertOk()->assertJsonPath('data.id', $proposalId);
        $this->assertSame('3.1', $proposal->fresh()->source_record['program_objectives']['number']);
        $this->postJson('/curricula/'.$proposalId.'/revisions', [
            'draftToken' => $page->viewData('draftToken'), 'title' => $original['label'],
            'effectiveYear' => $original['effective_year'], 'rows' => $proposal->source_record['subjects'],
            'expectedRevision' => $proposal->fresh()->source_record['edit_count'], 'reviewed' => true,
            'programObjectives' => [...$numberedObjectives, 'title' => 'Graduate educational objectives'],
        ])->assertOk()->assertJsonPath('data.id', $proposalId);
        $this->assertSame('Graduate educational objectives', $proposal->fresh()->source_record['program_objectives']['title']);
        $this->assertSame($original, CurriculumPublication::firstOrFail()->source_record);
    }

    public function test_outcome_only_revision_preserves_approved_history_and_requires_complete_groups_to_submit(): void
    {
        $this->withCredentials();
        config(['curriculum_publication.catalog' => true]);
        $id = $this->record('outcome-revision', [
            'college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => [],
            'subjects' => [[
                'code' => 'TEST 1100', 'title' => 'Original course', 'units' => '3',
                'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => 'None',
                'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
                'elective_group' => '', 'source_page' => null,
            ]],
        ]);
        app(Publisher::class)->publish($id);
        $original = CurriculumPublication::firstOrFail()->source_record;
        $subjectIds = CurriculumPublication::firstOrFail()->subject_ids;
        $editor = \App\Models\User::factory()->create();
        $editor->assignRole('Department Chair');
        $editor->givePermissionTo(\App\Models\Permission::findOrCreate('curricula.revise-approved', 'web'));
        $editor->givePermissionTo(\App\Models\Permission::findOrCreate('curricula.view-approved', 'web'));
        $oloi = \App\Models\User::factory()->create();
        $oloi->assignRole('OLOI');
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
        $this->assertSame($outcomes, $proposal->source_record['program_outcomes']);
        $this->assertSame($original, CurriculumPublication::where('record_id', $id)->firstOrFail()->source_record);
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
        $this->assertSame('draft', $proposal->fresh()->source_record['approval_status']);
        $this->postJson('/curricula/'.$proposalId.'/revisions', [...$body, 'expectedRevision' => 2])->assertOk();
        $this->postJson('/curricula/'.$proposalId.'/approval', ['action' => 'submit', 'confirmed' => true])->assertRedirect();
        $this->get('/curricula/'.$proposalId.'/edit')->assertForbidden();
        $this->actingAs($oloi)->get('/?curriculum='.$proposalId)->assertOk()->assertSee('Revised program outcome.');
        $this->postJson('/curricula/'.$proposalId.'/approval', ['action' => 'approve', 'confirmed' => true])->assertRedirect();
        $this->assertSame($original, CurriculumPublication::where('record_id', $id)->firstOrFail()->source_record);
        $published = CurriculumPublication::where('record_id', $proposalId)->firstOrFail();
        $this->assertSame(2, $published->source_record['version']);
        $this->assertSame($outcomes, $published->source_record['program_outcomes']);
        $this->assertSame($subjectIds, CurriculumPublication::where('record_id', $id)->firstOrFail()->subject_ids);
        $this->assertSame(900, DB::table('tbl_class_schedule')->value('subject_code'));
    }

    public function test_source_key_order_is_ignored_but_changed_values_are_rejected(): void
    {
        $publisher = app(Publisher::class);
        $id = $this->record('source-order');
        $publisher->publish($id);
        $source = CurriculumPublication::first()->source_record;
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
        $oloi->assignRole('OLOI');
        Schema::table('tbl_course', function (Blueprint $table) {
            $table->string('course_name')->nullable();
            $table->string('course_desc')->nullable();
        });
        DB::table('tbl_course')->where('course_id', 10)->update([
            'course_name' => 'BSAS', 'course_desc' => 'Bachelor of Science in Agricultural Systems',
        ]);
        config(['curriculum_publication.colleges' => ['agriculture' => 1], 'curriculum_publication.catalog' => true]);
        $this->post('/curricula/programs', ['college' => 'agriculture', 'name' => 'Bachelor of Science in Agricultural Systems'])->assertRedirect();
        $program = \App\Models\Curriculum\ProgramRequest::firstOrFail();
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
        $this->actingAs($oloi)->postJson('/curricula/'.$id.'/approval', ['action' => 'approve', 'confirmed' => true])->assertRedirect();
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
    }

    private function record(string $seed = 'one', array $changes = []): string
    {
        $id = 'manual-'.hash('sha256', $seed);
        $record = array_replace([
            'id' => $id, 'program_id' => self::PROGRAM, 'label' => 'Reviewed curriculum', 'approval_status' => 'approved',
            'version' => 1, 'effective_year' => '2024', 'source' => ['kind' => 'manual', 'pdf_path' => null, 'reference' => null],
            'program_outcomes' => $this->outcomes(),
            'program_objectives' => $this->objectives(),
            'subjects' => [[
                'code' => 'TEST 1100', 'title' => 'Source  title', 'units' => 3,
                'lecture_units' => '', 'laboratory_units' => '-', 'prerequisites' => 'NONE',
                'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
                'elective_group' => null, 'source_page' => null,
            ]],
        ], $changes);
        Storage::disk('local')->put('curriculum-imports/records/'.$id.'.json', json_encode($record));

        return $id;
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
        app(Publisher::class)->publish($id);
        $saved = CurriculumPublication::where('record_id', $id)->firstOrFail()->source_record;
        $this->assertSame('Track Alpha', $saved['subjects'][1]['specialization']);
        config(['curriculum_publication.catalog' => true]);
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
        config(['curriculum_publication.catalog' => true]);
        $editor = \App\Models\User::factory()->create();
        $editor->assignRole('Department Chair');
        $editor->givePermissionTo(\App\Models\Permission::findOrCreate('curricula.revise-approved', 'web'));
        $editor->givePermissionTo(\App\Models\Permission::findOrCreate('curricula.view-approved', 'web'));
        $oloi = \App\Models\User::factory()->create();
        $oloi->assignRole('OLOI');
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
        app(Publisher::class)->publish($id);
        $original = CurriculumPublication::first()->toArray();
        $this->actingAs($chair)->get('/curricula/'.$id.'/edit')->assertForbidden();
        $page = $this->actingAs($editor)->get('/curricula/'.$id.'/edit')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $body = ['draftToken' => $page->viewData('draftToken'), 'title' => 'Proposed edit',
            'effectiveYear' => '2024', 'rows' => $page->viewData('revision')['subjects'], 'reviewed' => true];
        $proposalId = $this->postJson('/curricula/'.$id.'/revisions', $body)->assertOk()->json('data.id');
        $this->assertNotSame($id, $proposalId);
        $proposal = \App\Models\Cais\CurriculumProposal::where('record_id', $proposalId)->firstOrFail();
        $this->assertSame('draft', $proposal->source_record['approval_status']);
        $this->assertNull($proposal->source_record['version']);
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
        $this->actingAs($oloi)->post($url, ['confirmed' => true, 'action' => 'return', 'remarks' => 'Please correct it.'])->assertRedirect();
        $this->postJson($url, ['confirmed' => true, 'action' => 'return', 'remarks' => 'Duplicate'])->assertUnprocessable();
        $this->actingAs($editor)->postJson($url, ['confirmed' => true, 'action' => 'submit'])->assertUnprocessable();
        $body = $edit();
        $body['rows'][0]['title'] = 'Final correction';
        $this->postJson('/curricula/'.$proposalId.'/revisions', $body)->assertOk();
        $this->post($url, ['confirmed' => true, 'action' => 'submit'])->assertRedirect();
        $this->actingAs($oloi)->get('/?curriculum='.$proposalId.'&scope=all')->assertOk()
            ->assertSee('Approve curriculum')->assertSee('Please correct it.');
        // Database JSON round trips can reorder object keys without changing source values.
        $proposal->refresh();
        $snapshot = $proposal->source_record;
        $snapshot['source'] = array_reverse($snapshot['source'], true);
        $proposal->update(['source_record' => $snapshot]);
        $this->post($url, ['confirmed' => true, 'action' => 'approve'])->assertRedirect()->assertSessionHasNoErrors();
        $official = CurriculumPublication::where('record_id', $proposalId)->firstOrFail();
        $this->assertSame(2, $official->source_record['version']);
        $this->assertSame([1, 2], CurriculumVersion::orderBy('id')->pluck('version_number')->all());
        $this->assertSame(0, CurriculumVersion::where('curriculum_id', $official->curriculum_id)->value('status'));
        $this->assertSame($original, CurriculumPublication::where('record_id', $id)->first()->toArray());
        $this->assertNotSame($original['subject_ids'], $official->subject_ids);
        $this->assertSame(900, DB::table('tbl_class_schedule')->value('subject_code'));
        $this->postJson($url, ['confirmed' => true, 'action' => 'approve'])->assertUnprocessable();
        $this->assertSame(2, Curriculum::count());
        $this->assertSame(0, \App\Models\Cais\CurriculumProposal::open()->count());
        $this->assertEqualsCanonicalizing([$id, $proposalId], app(\App\Services\Curriculum\Catalog\Snapshots::class)->all()->pluck('record_id')->all());
    }

    public function test_approving_a_legacy_draft_revision_replaces_its_catalog_entry_without_deleting_history(): void
    {
        $this->withCredentials();
        config(['curriculum_publication.catalog' => true]);
        $chair = auth()->user();
        $oloi = \App\Models\User::factory()->create();
        $oloi->assignRole('OLOI');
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
        app(Publisher::class)->publish($id, retainRemoved: true);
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
        $this->actingAs($oloi)->post($url, ['action' => 'approve', 'confirmed' => true])->assertRedirect()->assertSessionHasNoErrors();

        $official = CurriculumPublication::where('record_id', $proposalId)->firstOrFail();
        $this->assertSame(1, $official->source_record['version']);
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
        app(Publisher::class)->publish($independent, retainRemoved: true);
        $this->assertEqualsCanonicalizing([$proposalId, $independent], $snapshots->active($snapshots->all())->pluck('record_id')->all());
    }

    public function test_map_only_revisions_keep_approved_history_and_validate_the_legend_before_submission(): void
    {
        $this->withCredentials();
        config(['curriculum_publication.catalog' => true]);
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
        app(Publisher::class)->publish($id);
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
        $this->assertSame($map, $proposal->source_record['curriculum_map']);
        $this->assertEquals($outcomes, $proposal->source_record['program_outcomes']);
        $this->assertSame($original, CurriculumPublication::where('record_id', $id)->firstOrFail()->toArray());
        $snapshot = $proposal->source_record;
        $invalid = $snapshot;
        $invalid['curriculum_map']['rows'][0]['cells'][$outcomes['all_programs'][0]['id']] = (string) \Illuminate\Support\Str::uuid();
        $proposal->update(['source_record' => $invalid]);
        $url = '/curricula/'.$proposalId.'/approval';
        $this->postJson($url, ['action' => 'submit', 'confirmed' => true])->assertUnprocessable();
        $this->assertSame('draft', $proposal->fresh()->source_record['approval_status']);
        $proposal->update(['source_record' => $snapshot]);
        $this->post($url, ['action' => 'submit', 'confirmed' => true])->assertRedirect()->assertSessionHasNoErrors();
        $oloi = \App\Models\User::factory()->create();
        $oloi->assignRole('OLOI');
        $this->actingAs($oloi)->post($url, ['action' => 'approve', 'confirmed' => true])->assertRedirect()->assertSessionHasNoErrors();
        $approved = CurriculumPublication::where('record_id', $proposalId)->firstOrFail();
        $this->assertEquals($map, $approved->source_record['curriculum_map']);
        $this->assertSame(2, $approved->source_record['version']);
        $this->assertSame($original, CurriculumPublication::where('record_id', $id)->firstOrFail()->toArray());
        $this->assertSame(900, DB::table('tbl_class_schedule')->value('subject_code'));
    }

    public function test_unfinished_pdf_proposal_retains_source_and_failed_approval_rolls_back(): void
    {
        $this->withCredentials();
        config(['curriculum_publication.catalog' => true]);
        $chair = auth()->user();
        $oloi = \App\Models\User::factory()->create();
        $oloi->assignRole('OLOI');
        $fixture = $this->record('pdf-proposal-fixture');
        $row = json_decode(Storage::disk('local')->get('curriculum-imports/records/'.$fixture.'.json'), true)['subjects'][0];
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
        $this->assertFalse(\App\Models\Cais\CurriculumProposal::first()->source_record['reviewed']);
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
            app(\App\Services\Curriculum\Approval\ApprovalService::class)->transition($oloi, $id, 'approve', 'Approved note');
            $this->fail('Approval should fail when publishing fails.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated approval failure', $exception->getMessage());
        } finally {
            Subject::flushEventListeners();
        }
        $this->assertSame(0, CurriculumPublication::count());
        $this->assertSame(0, Curriculum::count());
        $this->assertSame(0, CurriculumVersion::count());
        $this->assertSame('submitted', \App\Models\Cais\CurriculumProposal::first()->source_record['approval_status']);
        $this->post($url, ['confirmed' => true, 'action' => 'approve'])->assertRedirect();
        $this->assertSame(1, CurriculumVersion::first()->version_number);
        $this->assertSame('%PDF-1.4 original-source', Storage::disk('local')->get('curriculum-imports/sources/'.$id.'.pdf'));
        $official = CurriculumPublication::first()->source_record;
        $this->assertSame('Completed PDF subject', $official['subjects'][0]['title']);
        $this->assertSame('Source  title', $official['extraction']['subjects'][0]['title']);
    }

    public function test_publication_is_inactive_idempotent_preserves_source_and_existing_schedules(): void
    {
        $id = $this->record();
        $publisher = app(Publisher::class);
        $publisher->plan($id);
        $this->assertSame(0, Curriculum::query()->count());
        $curriculumId = $publisher->publish($id);
        $this->assertSame($curriculumId, $publisher->publish($id));
        $this->assertSame(1, Curriculum::query()->count());
        $this->assertSame(0, CurriculumVersion::query()->first()->status);
        $this->assertNotNull(Curriculum::query()->first()->approved_date);
        $published = CurriculumPublication::query()->first();
        $this->assertSame('-', $published->source_record['subjects'][0]['laboratory_units']);
        $this->assertSame('', $published->source_record['subjects'][0]['lecture_units']);
        $this->assertSame('Source  title', $published->curriculum->subjects->first()->description);
        $this->assertSame($published->subject_ids[0], $published->curriculum->subjects->first()->id);
        $this->assertSame(900, DB::table('tbl_class_schedule')->value('subject_code'));
        $this->assertSame('schedule-old', Subject::query()->findOrFail(900)->sched_id);
        Storage::disk('local')->assertExists('curriculum-imports/records/'.$id.'.json');
        $other = $publisher->publish($this->record('two'));
        $this->assertNotSame($curriculumId, $other);
        $this->assertSame([1, 1], CurriculumVersion::query()->pluck('version_number')->all());
    }

    public function test_missing_mapping_and_disabled_publication_do_not_write(): void
    {
        $id = $this->record();
        config(['curriculum_publication.programs' => []]);
        $this->artisan('curriculum:publish', ['record' => $id])->assertFailed();
        config(['curriculum_publication.enabled' => false]);
        $this->artisan('curriculum:publish', ['record' => $id, '--write' => true])->assertFailed();
        $this->assertSame(0, Curriculum::query()->count());
    }

    public function test_changed_published_record_is_rejected_without_overwriting_subjects(): void
    {
        $publisher = app(Publisher::class);
        $id = $this->record();
        $publisher->publish($id);
        $this->record('one', ['label' => 'Changed']);
        try {
            $publisher->publish($id);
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
            app(Publisher::class)->publish($this->record());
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
            $this->artisan('curriculum:publish', ['record' => $this->record((string) $index, $changes), '--write' => true])->assertFailed();
        }
        $this->assertSame(0, Curriculum::query()->count());
        $this->assertSame('publication_test', (new Program())->getConnectionName());
    }

    public function test_database_catalog_survives_missing_json_and_withdrawal_retains_subjects(): void
    {
        $id = $this->record('catalog', ['effective_year' => null, 'college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => []]);
        app(Publisher::class)->publish($id);
        config(['curriculum_publication.catalog' => true]);
        Storage::disk('local')->delete('curriculum-imports/records/'.$id.'.json');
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
        config(['curriculum_publication.catalog' => true]);
        $page = $this->get('/curricula/create')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $fixture = $this->record('http');
        $row = json_decode(Storage::disk('local')->get('curriculum-imports/records/'.$fixture.'.json'), true)['subjects'][0];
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
        $this->assertNull($proposal->source_record['version']);
        $this->assertSame('draft', $proposal->source_record['approval_status']);
        $this->assertSame(0, CurriculumPublication::count());
        $this->assertSame(0, Curriculum::count());
        $this->assertSame(0, CurriculumVersion::count());
        $this->assertSame(1, Subject::count());
        $this->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'submit'])->assertRedirect();
        $this->get('/curricula/'.$id.'/edit')->assertForbidden();
        $oloi = \App\Models\User::factory()->create();
        $oloi->assignRole('OLOI');
        $this->actingAs($oloi)->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'approve'])->assertRedirect();
        $this->assertSame(1, CurriculumVersion::first()->version_number);
        $this->assertSame('Database save', Curriculum::first()->code);
        $this->assertSame('GEELC 1', Subject::where('curriculum_id', Curriculum::first()->id)->value('code'));
        $this->assertSame(0, CurriculumVersion::first()->status);
        $this->assertSame(900, DB::table('tbl_class_schedule')->value('subject_code'));
        $this->postJson('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'approve'])->assertUnprocessable();
        $this->assertSame(1, Curriculum::count());
    }

    public function test_withdrawn_pdf_can_be_reimported_without_overwriting_archive(): void
    {
        config(['curriculum_publication.catalog' => true]);
        $store = app(\App\Services\Curriculum\Import\ImportStore::class);
        $fixture = $this->record('fixture');
        $row = json_decode(Storage::disk('local')->get('curriculum-imports/records/'.$fixture.'.json'), true)['subjects'][0];
        $row['source_page'] = 1;
        $row['lecture_units'] = '3';
        $row['laboratory_units'] = '0';
        $this->mock(\App\Services\Curriculum\Import\ProgramOfStudyExtractor::class)->shouldReceive('extract')->times(3)->andReturn([
            'pages' => [1], 'page_count' => 1, 'subjects' => [$row], 'source_rows' => [], 'review_notes' => [], 'semester_totals' => [],
        ]);
        $pdf = fn () => \Illuminate\Http\UploadedFile::fake()->createWithContent('Bachelor_of_Science_in_Agriculture.pdf', '%PDF-1.4 same-content');
        $metadata = ['program' => self::PROGRAM, 'title' => 'Repeat PDF', 'effectiveYear' => '2024'];
        $first = $store->preview($pdf(), $metadata, 'owner');
        $old = $store->save($first['token'], 'owner', $first['subjects']);
        app(Publisher::class)->publish($old, approvedRecord: [...json_decode(Storage::disk('local')->get('curriculum-imports/records/'.$old.'.json'), true), 'approval_status' => 'approved']);
        $archive = Storage::disk('local')->get('curriculum-imports/records/'.$old.'.json');
        app(\App\Services\Curriculum\Revision\RemovalService::class)->remove($old);
        $next = $store->preview($pdf(), $metadata, 'owner');
        $parallel = $store->preview($pdf(), $metadata, 'another-owner');
        $new = $store->save($next['token'], 'owner', $next['subjects']);
        $this->assertNotSame($old, $new);
        $this->assertSame($new, $store->draft($parallel['token'], 'another-owner')['id']);
        $this->assertSame($new, $store->save($next['token'], 'owner', $next['subjects']));
        app(Publisher::class)->publish($new, approvedRecord: [...json_decode(Storage::disk('local')->get('curriculum-imports/records/'.$new.'.json'), true), 'approval_status' => 'approved']);
        $this->assertSame($archive, Storage::disk('local')->get('curriculum-imports/records/'.$old.'.json'));
        $this->assertSame(2, CurriculumPublication::query()->count());
        $this->assertSame(1, CurriculumPublication::query()->whereNull('removed_at')->count());
        $this->expectException(ValidationException::class);
        $store->preview($pdf(), $metadata, 'owner');
    }

    public function test_fractional_units_and_unrelated_majors_are_rejected(): void
    {
        $id = $this->record();
        $path = 'curriculum-imports/records/'.$id.'.json';
        $record = json_decode(Storage::disk('local')->get($path), true);
        $record['subjects'][0]['units'] = 2.5;
        Storage::disk('local')->put($path, json_encode($record));
        $this->artisan('curriculum:publish', ['record' => $id, '--write' => true])->assertFailed();
        $specialization = collect(app(\App\Services\Curriculum\Reference\ProgramManifest::class)->reference()['programs'])
            ->first(fn ($entry) => $entry['major_name'] !== null);
        config(['curriculum_publication.programs.'.$specialization['id'] => ['course_id' => 10, 'major_id' => 20]]);
        DB::table('tbl_major')->insert(['major_id' => 20, 'course_id' => 99]);
        $id = $this->record('specialization', ['program_id' => $specialization['id']]);
        $this->artisan('curriculum:publish', ['record' => $id, '--write' => true])->assertFailed();
        $this->assertSame(0, Curriculum::query()->count());
    }

    public function test_retained_file_without_publication_does_not_block_reimport(): void
    {
        config(['curriculum_publication.catalog' => true]);
        $fixture = $this->record('orphan-row');
        $row = json_decode(Storage::disk('local')->get('curriculum-imports/records/'.$fixture.'.json'), true)['subjects'][0];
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
        $record = json_decode(Storage::disk('local')->get('curriculum-imports/records/'.$manualId.'.json'), true);
        $id = 'import-'.hash('sha256', 'pdf');
        $record['id'] = $id;
        $record['subjects'][0]['source_page'] = 1;
        $pdfPath = 'curriculum-imports/sources/'.$id.'.pdf';
        $record['source'] = ['pdf_path' => $pdfPath, 'sha256' => hash('sha256', 'original-pdf'), 'pages' => [1]];
        Storage::disk('local')->put('curriculum-imports/records/'.$id.'.json', json_encode($record));
        $this->artisan('curriculum:publish', ['record' => $id, '--write' => true])->assertFailed();
        Storage::disk('local')->put($pdfPath, 'original-pdf');
        $this->artisan('curriculum:publish', ['record' => $id, '--write' => true])->assertSuccessful();
        $this->assertSame('original-pdf', Storage::disk('local')->get($pdfPath));
        $this->assertSame($record, CurriculumPublication::query()->first()->source_record);
        config(['curriculum_publication.catalog' => true]);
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
            new \App\Data\Curriculum\ChecklistSubmission($token, $owner, $rows, ['title' => $record['label'], 'effectiveYear' => '2024'])
        );
        $revision = \App\Models\Cais\CurriculumProposal::where('record_id', $newId)->firstOrFail()->source_record;
        $this->assertSame($record['source'], $revision['source']);
        $this->assertNull($revision['version']);
        $this->assertSame('3', $revision['subjects'][0]['units']);
        $this->assertNull($revision['subjects'][1]['source_page']);
        $this->assertSame('original-pdf', Storage::disk('local')->get($pdfPath));
        $this->assertSame($record, CurriculumPublication::query()->where('record_id', $id)->first()->source_record);
    }
}
