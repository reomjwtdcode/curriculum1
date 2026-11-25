<?php

namespace Tests\Feature;

use App\Models\Cais\ChangeLogEntry;
use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\OadDetail;
use App\Models\Cais\SemesterComment;
use App\Models\Curriculum\WorkingDraft;
use App\Models\User;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Approval\ApprovalStatus;
use App\Services\Curriculum\Approval\SemesterComments;
use App\Services\Curriculum\ChangeLog\ChangeLog;
use App\Services\Curriculum\Validation\CourseIdentity;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Smalot\PdfParser\Parser;
use Tests\Fixtures\PublishesApprovedCurricula;
use Tests\TestCase;

/**
 * The Department Chair's semester notes (stored as semester comments), written in the editor's semester cards while
 * the curriculum is a draft or returned (MD/30_Semester_Comments.md). The curriculum page only shows them.
 */
class SemesterCommentsTest extends TestCase
{
    use PublishesApprovedCurricula;

    private const COMMENT = 'Units follow CMO No. 25, s. 2015.';

    private ?string $draftToken = null;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->withCredentials();
    }

    /** Saves the curriculum through the editor, keeping its subjects, with these semester notes. */
    private function saveNotes(string $id, array $notes): TestResponse
    {
        // The editor's form token comes from the entry page (as the Chair, on the first call).
        $this->draftToken ??= $this->get('/curricula/create')->assertOk()->viewData('draftToken');
        $this->withCookie(config('session.cookie'), session()->getId());
        $record = $this->savedRecord($id);

        return $this->postJson('/curricula/'.$id.'/revisions', [
            'draftToken' => $this->draftToken, 'title' => $record['label'], 'effectiveYear' => $record['effective_year'] ?? '',
            'rows' => app(CourseIdentity::class)->editorRows($id, $record['subjects']),
            'expectedRevision' => $record['edit_count'] ?? 0, 'reviewed' => true, 'semesterNotes' => $notes,
        ]);
    }

    private function notes(string $id): array
    {
        return app(SemesterComments::class)->forRecord($id);
    }

    private function user(string $role, string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole($role);

        return $user;
    }

    private function pdfText(string $url): string
    {
        return (new Parser())->parseContent($this->get($url)->assertOk()->getContent())->getText();
    }

    public function test_the_chair_writes_notes_in_the_editor_while_draft_or_returned_and_they_stay_out_of_the_final_pdfs(): void
    {
        $chair = auth()->user();
        $id = $this->submittableDraft([$this->bsitRow(), $this->bsitRow(['code' => 'IT 1200', 'title' => 'Programming 1', 'semester' => 2])]);
        $oloi = $this->user(Roles::OLOI_APPROVER, 'Olivia OLOI');
        $other = $this->user(Roles::CHAIR, 'Other chair');
        $other->curriculumPrograms()->create(['program_key' => 'bachelor-of-science-in-agriculture']);

        // Draft: notes are saved with the editor's save (trimmed; empty ones left out). The editor reopens with them;
        // the curriculum page only shows them.
        $this->saveNotes($id, ['1-1' => 'First draft of the note.', '1-2' => '  Draft note.  ', '2-3' => ''])->assertOk();
        $this->assertSame(['1-1' => 'First draft of the note.', '1-2' => 'Draft note.'], $this->notes($id));
        $this->get(route('curricula.edit', $id))->assertOk()->assertSee('data-initial-notes', false)->assertSee('Draft note.');
        $this->get('/?curriculum='.$id.'&scope=all')->assertOk()
            ->assertSee("Department Chair's note", false)->assertSee('Draft note.')->assertDontSee('Add note')->assertDontSee('Save note');

        // Refused: a semester without subjects, an unknown semester, a too-long note, OLOI and a Chair of another program.
        $this->saveNotes($id, ['2-1' => 'No such semester.'])->assertUnprocessable()->assertJsonValidationErrors('semesterNotes.2-1');
        $this->saveNotes($id, ['7-1' => 'Year 7.'])->assertUnprocessable()->assertJsonValidationErrors('semesterNotes');
        $this->saveNotes($id, ['1-1' => str_repeat('x', 2001)])->assertUnprocessable()->assertJsonValidationErrors('semesterNotes.1-1');
        $this->actingAs($oloi)->saveNotes($id, ['1-1' => 'OLOI may not.'])->assertForbidden();
        $this->actingAs($other)->saveNotes($id, ['1-1' => 'Not my program.'])->assertForbidden();
        $this->assertSame(['1-1' => 'First draft of the note.', '1-2' => 'Draft note.'], $this->notes($id));

        // Submitted: locked until OLOI returns it.
        $this->actingAs($chair)->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'submit'])->assertSessionHasNoErrors();
        $this->saveNotes($id, ['1-1' => 'Changed after submitting.'])->assertForbidden();
        $this->actingAs($oloi)->post('/curricula/'.$id.'/approval', [
            'confirmed' => true, 'action' => 'return-ched', 'remarks' => 'CHED asks about the units.',
        ])->assertSessionHasNoErrors();

        // Returned: a save that only changes notes is accepted, but a note is not a correction.
        $this->actingAs($chair)->saveNotes($id, ['1-1' => self::COMMENT, '1-2' => ''])->assertOk();
        $this->assertSame(['1-1' => self::COMMENT], $this->notes($id));
        $this->assertSame(ApprovalStatus::RETURNED, $this->savedRecord($id)['approval_status']);
        $this->postJson('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'submit'])
            ->assertUnprocessable()->assertJsonValidationErrors('approval');
        $this->saveCorrection($id, 'Computing and Society');
        $this->assertSame(['1-1' => self::COMMENT], $this->notes($id), 'A save without notes leaves them alone.');
        $this->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'submit'])->assertSessionHasNoErrors();

        // The change log keeps the Chair's words, newest first.
        $noteLines = array_values(array_filter(
            app(ChangeLog::class)->forSeries($id)->all(),
            fn (array $line) => str_starts_with($line['change'], 'Semester note'),
        ));
        $this->assertSame(
            ['Semester note removed', 'Semester note changed', 'Semester note added', 'Semester note added'],
            array_column($noteLines, 'change'),
        );
        $this->assertSame(['Year 1, Second Semester.'], $noteLines[0]['details']);
        $this->assertSame(['Year 1, First Semester: "'.self::COMMENT.'"'], $noteLines[1]['details']);
        $this->assertSame(['Year 1, Second Semester: "Draft note."'], $noteLines[2]['details']);

        // OLOI sees the note, read-only, until the final approval.
        $this->actingAs($oloi)->get('/?curriculum='.$id.'&scope=all')->assertOk()->assertSee(self::COMMENT)->assertDontSee('Save note');
        $this->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'approve-oloi'])->assertSessionHasNoErrors();
        $this->get('/?curriculum='.$id.'&scope=all')->assertOk()->assertSee(self::COMMENT);
        config(['curriculum_publication.enabled' => true]);
        $this->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20'])->assertSessionHasNoErrors();

        // Approved: kept in the database, hidden on the page, never on the Program of Study or OAD Checklist.
        $this->assertSame(1, SemesterComment::where('record_id', $id)->count());
        $this->actingAs($chair)->get('/?curriculum='.$id.'&scope=all')->assertOk()->assertDontSee(self::COMMENT);
        foreach (['/curricula/'.$id.'/download', '/curricula/'.$id.'/download/oad-checklist'] as $url) {
            $text = $this->pdfText($url);
            $this->assertStringContainsString('Computing and Society', $text);
            $this->assertStringNotContainsString('CMO No. 25', $text);
        }
    }

    public function test_a_new_manual_entry_and_its_private_working_draft_keep_their_notes(): void
    {
        $page = $this->get('/curricula/create')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $form = [
            'program' => 'bachelor-of-science-in-information-technology', 'major' => '', 'title' => 'BSIT 2025',
            'effectiveYear' => '', 'sourceReference' => '', 'rows' => [$this->bsitRow()],
            'semesterNotes' => ['1-1' => self::COMMENT, '1-2' => ''],
        ];

        // A private working draft keeps the notes as typed (no subject check yet).
        $draftId = $this->postJson('/curricula/drafts', [...$form, 'semesterNotes' => ['1-1' => self::COMMENT, '3-2' => 'Later.']])
            ->assertOk()->json('data.id');
        $this->assertSame(['1-1' => self::COMMENT, '3-2' => 'Later.'], WorkingDraft::findOrFail($draftId)->payload['semesterNotes']);
        $this->get('/curricula/drafts/'.$draftId.'/edit')->assertOk()->assertSee('Later.');

        // Saving the entry: a note needs a semester with subjects; then the notes go to the new draft proposal.
        $save = [...$form, 'draftToken' => $page->viewData('draftToken'), 'reviewed' => true, 'workingDraftId' => $draftId];
        $this->postJson('/curricula/manual', [...$save, 'semesterNotes' => ['3-2' => 'Later.']])
            ->assertUnprocessable()->assertJsonValidationErrors('semesterNotes.3-2');
        $id = $this->postJson('/curricula/manual', $save)->assertOk()->json('data.id');
        $this->assertSame(['1-1' => self::COMMENT], $this->notes($id));
        $this->assertSame(1, ChangeLogEntry::where('action', ChangeLog::SEMESTER_COMMENT)->count());

        // Retrying the same form changes nothing.
        $this->assertSame($id, $this->postJson('/curricula/manual', $save)->assertOk()->json('data.id'));
        $this->assertSame(1, ChangeLogEntry::where('action', ChangeLog::SEMESTER_COMMENT)->count());
    }

    public function test_notes_on_an_older_returned_curriculum_move_to_its_correction_proposal(): void
    {
        // An older curriculum (not a proposal) that OLOI returned: its corrections are saved as a new proposal.
        $id = $this->publishApproved([$this->bsitRow()]);
        $this->changeSavedRecord($id, ['approval_status' => ApprovalStatus::RETURNED]);
        SemesterComment::create(['record_id' => $id, 'year_level' => 1, 'semester' => 1, 'comment' => self::COMMENT]);
        $this->get(route('curricula.edit', $id))->assertOk()->assertSee(self::COMMENT);

        $proposalId = $this->saveCorrection($id, 'Computing and Society');
        $this->assertNotSame($id, $proposalId);
        $this->assertSame(['1-1' => self::COMMENT], $this->notes($proposalId));
        $this->get(route('curricula.edit', $proposalId))->assertOk()->assertSee(self::COMMENT);
        $this->assertSame(0, ChangeLogEntry::where('action', ChangeLog::SEMESTER_COMMENT)->count(), 'Copying is not a new note.');
    }

    public function test_notes_on_an_older_draft_move_to_its_proposal_without_its_oad_details(): void
    {
        // An older curriculum (not a proposal) that is still a draft: edits are saved as a new proposal.
        $id = $this->publishApproved([$this->bsitRow()]);
        $this->changeSavedRecord($id, ['approval_status' => ApprovalStatus::DRAFT]);
        OadDetail::create(['record_id' => $id, 'bor_resolution' => '45']);

        $proposalId = $this->saveNotes($id, ['1-1' => self::COMMENT])->assertOk()->json('data.id');
        $this->assertNotSame($id, $proposalId);
        $this->assertSame(['1-1' => self::COMMENT], $this->notes($proposalId));
        $this->assertSame([], $this->notes($id), 'The older draft itself is not changed.');
        $this->assertSame(1, ChangeLogEntry::where('action', ChangeLog::SEMESTER_COMMENT)->count());
        $this->assertFalse(OadDetail::where('record_id', $proposalId)->exists(), 'OAD details move only with a returned curriculum.');
    }

    public function test_a_revision_of_an_approved_curriculum_starts_without_notes(): void
    {
        $id = $this->publishApproved([$this->bsitRow()]);
        SemesterComment::create(['record_id' => $id, 'year_level' => 1, 'semester' => 1, 'comment' => 'From an earlier review.']);
        auth()->user()->givePermissionTo('curricula.revise-approved');
        $this->get(route('curricula.edit', $id))->assertOk()->assertDontSee('From an earlier review.');

        $proposalId = $this->saveCorrection($id, 'Computing and Society');

        $this->assertTrue(CurriculumProposal::where('record_id', $proposalId)->exists());
        $this->assertSame([], $this->notes($proposalId));
        $this->get('/?curriculum='.$proposalId.'&scope=all')->assertOk()->assertDontSee('From an earlier review.');
    }
}
