<?php

namespace Tests\Feature;

use App\Models\Cais\ChangeLogEntry;
use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\OadDetail;
use App\Models\Cais\SemesterComment;
use App\Models\User;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Approval\ApprovalStatus;
use App\Services\Curriculum\ChangeLog\ChangeLog;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Tests\Fixtures\PublishesApprovedCurricula;
use Tests\TestCase;

/** The Department Chair's notes on the semesters of a draft or returned curriculum (MD/30_Semester_Comments.md). */
class SemesterCommentsTest extends TestCase
{
    use PublishesApprovedCurricula;

    private const COMMENT = 'Units follow CMO No. 25, s. 2015.';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->withCredentials();
    }

    private function comment(string $id, int $year, int $semester, ?string $text): \Illuminate\Testing\TestResponse
    {
        return $this->put('/curricula/'.$id.'/semester-comments', ['year_level' => $year, 'semester' => $semester, 'comment' => $text]);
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

    public function test_the_chair_writes_notes_on_drafts_and_returned_curricula_and_they_stay_out_of_the_final_pdfs(): void
    {
        $chair = auth()->user();
        $id = $this->submittableDraft([$this->bsitRow(), $this->bsitRow(['code' => 'IT 1200', 'title' => 'Programming 1', 'semester' => 2])]);
        $oloi = $this->user(Roles::OLOI, 'Olivia OLOI');
        $other = $this->user(Roles::CHAIR, 'Other chair');
        $other->curriculumPrograms()->create(['program_key' => 'bachelor-of-science-in-agriculture']);

        // Draft: the Chair may already write a note; OLOI and a Chair of another program may not.
        $this->get('/?curriculum='.$id.'&scope=all')->assertOk()->assertSee('Add note');
        $this->comment($id, 1, 2, 'Draft note.')->assertStatus(303)->assertSessionHasNoErrors();
        $this->actingAs($oloi)->comment($id, 1, 1, 'OLOI may not.')->assertForbidden();
        $this->actingAs($other)->comment($id, 1, 1, 'Not my program.')->assertForbidden();
        $this->assertSame(['Draft note.'], SemesterComment::where('record_id', $id)->pluck('comment')->all());

        // Submitted: locked until OLOI returns it.
        $this->actingAs($chair)->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'submit'])->assertSessionHasNoErrors();
        $this->comment($id, 1, 2, 'Changed after submitting.')->assertForbidden();
        $this->get('/?curriculum='.$id.'&scope=all')->assertOk()->assertSee('Draft note.')->assertDontSee('Edit note');
        $this->actingAs($oloi)->post('/curricula/'.$id.'/approval', [
            'confirmed' => true, 'action' => 'return-ched', 'remarks' => 'CHED asks about the units.',
        ])->assertSessionHasNoErrors();

        // Returned: the Chair adds, changes and removes notes.
        $this->actingAs($chair)->get('/?curriculum='.$id.'&scope=all')->assertOk()->assertSee('Add note');
        $this->comment($id, 1, 1, 'First draft of the note.')->assertStatus(303)->assertSessionHas('curriculum-success', 'Semester note saved.');
        $this->comment($id, 1, 1, '  '.self::COMMENT.'  ')->assertStatus(303);
        $this->comment($id, 1, 2, 'Temporary.')->assertStatus(303);
        $this->comment($id, 1, 2, '')->assertStatus(303)->assertSessionHas('curriculum-success', 'Semester note removed.');
        $this->assertSame([self::COMMENT], SemesterComment::where('record_id', $id)->pluck('comment')->all());
        $this->get('/?curriculum='.$id.'&scope=all')->assertOk()
            ->assertSee("Department Chair's note", false)->assertSee(self::COMMENT)->assertSee('Edit note');

        // Refused: a semester without subjects, a too-long note, OLOI, and a Chair of another program.
        $this->comment($id, 2, 1, 'No such semester.')->assertSessionHasErrors('semester');
        $this->comment($id, 1, 1, str_repeat('x', 2001))->assertSessionHasErrors('comment');
        $this->actingAs($oloi)->comment($id, 1, 1, 'OLOI may not.')->assertForbidden();
        $this->actingAs($other)->comment($id, 1, 1, 'Not my program.')->assertForbidden();
        $this->assertSame([self::COMMENT], SemesterComment::where('record_id', $id)->pluck('comment')->all());

        // The change log keeps the Chair's words, newest first, back to the note written on the draft.
        $lines = app(ChangeLog::class)->forSeries($id)->all();
        $noteLines = array_values(array_filter($lines, fn (array $line) => str_starts_with($line['change'], 'Semester note')));
        $this->assertSame(
            ['Semester note removed', 'Semester note changed', 'Semester note changed', 'Semester note added', 'Semester note added'],
            array_column($noteLines, 'change'),
        );
        $this->assertSame(['Year 1, Second Semester.'], $noteLines[0]['details']);
        $this->assertSame(['Year 1, First Semester: "'.self::COMMENT.'"'], $noteLines[2]['details']);
        $this->assertSame(['Year 1, Second Semester: "Draft note."'], $noteLines[4]['details']);

        // A note is not a correction: resubmitting still needs a saved change to the checklist.
        $this->actingAs($chair)->postJson('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'submit'])
            ->assertUnprocessable()->assertJsonValidationErrors('approval');
        $this->saveCorrection($id, 'Computing and Society');
        $this->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'submit'])->assertSessionHasNoErrors();

        // Locked after resubmission; OLOI sees the note, read-only, until the final approval.
        $this->comment($id, 1, 1, 'Changed after submitting.')->assertForbidden();
        $this->actingAs($oloi)->get('/?curriculum='.$id.'&scope=all')->assertOk()->assertSee(self::COMMENT)->assertDontSee('Edit note');
        $this->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'approve-oloi'])->assertSessionHasNoErrors();
        $this->get('/?curriculum='.$id.'&scope=all')->assertOk()->assertSee(self::COMMENT);
        config(['curriculum_publication.enabled' => true]);
        $this->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'approve', 'ched_noted_on' => '2026-11-20'])->assertSessionHasNoErrors();

        // Approved: kept in the database, hidden on the page, never on the Program of Study or OAD Checklist.
        $this->assertSame(1, SemesterComment::where('record_id', $id)->count());
        $this->actingAs($chair)->get('/?curriculum='.$id.'&scope=all')->assertOk()->assertDontSee(self::COMMENT)->assertDontSee('Add note');
        foreach (['/curricula/'.$id.'/download', '/curricula/'.$id.'/download/oad-checklist'] as $url) {
            $text = $this->pdfText($url);
            $this->assertStringContainsString('Computing and Society', $text);
            $this->assertStringNotContainsString('CMO No. 25', $text);
        }
    }

    public function test_comments_on_an_older_returned_curriculum_move_to_its_correction_proposal(): void
    {
        // An older curriculum (not a proposal) that OLOI returned: its corrections are saved as a new proposal.
        $id = $this->publishApproved([$this->bsitRow()]);
        $this->changeSavedRecord($id, ['approval_status' => 'returned']);
        $this->comment($id, 1, 1, self::COMMENT)->assertStatus(303)->assertSessionHasNoErrors();

        $proposalId = $this->saveCorrection($id, 'Computing and Society');
        $this->assertNotSame($id, $proposalId);
        $this->assertSame(self::COMMENT, SemesterComment::where('record_id', $proposalId)->value('comment'));
        // The correction proposal is a draft, so the Chair can keep editing its notes.
        $this->get('/?curriculum='.$proposalId.'&scope=all')->assertOk()->assertSee(self::COMMENT)->assertSee('Edit note');
        $this->assertSame(1, ChangeLogEntry::where('action', ChangeLog::SEMESTER_COMMENT)->count(), 'Copying is not a new comment.');
    }

    public function test_notes_on_an_older_draft_move_to_its_proposal_without_its_oad_details(): void
    {
        // An older curriculum (not a proposal) that is still a draft: edits are saved as a new proposal.
        $id = $this->publishApproved([$this->bsitRow()]);
        $this->changeSavedRecord($id, ['approval_status' => ApprovalStatus::DRAFT]);
        OadDetail::create(['record_id' => $id, 'bor_resolution' => '45']);
        $this->comment($id, 1, 1, self::COMMENT)->assertStatus(303)->assertSessionHasNoErrors();

        $proposalId = $this->saveCorrection($id, 'Computing and Society');
        $this->assertNotSame($id, $proposalId);
        $this->assertSame(self::COMMENT, SemesterComment::where('record_id', $proposalId)->value('comment'));
        $this->get('/?curriculum='.$proposalId.'&scope=all')->assertOk()->assertSee(self::COMMENT)->assertSee('Edit note');
        $this->assertSame(1, ChangeLogEntry::where('action', ChangeLog::SEMESTER_COMMENT)->count(), 'Copying is not a new note.');
        $this->assertFalse(OadDetail::where('record_id', $proposalId)->exists(), 'OAD details move only with a returned curriculum.');
    }

    public function test_a_revision_of_an_approved_curriculum_starts_without_comments(): void
    {
        $id = $this->publishApproved([$this->bsitRow()]);
        SemesterComment::create(['record_id' => $id, 'year_level' => 1, 'semester' => 1, 'comment' => 'From an earlier review.']);
        auth()->user()->givePermissionTo('curricula.revise-approved');

        $proposalId = $this->saveCorrection($id, 'Computing and Society');

        $this->assertTrue(CurriculumProposal::where('record_id', $proposalId)->exists());
        $this->assertSame(0, SemesterComment::where('record_id', $proposalId)->count());
        $this->get('/?curriculum='.$proposalId.'&scope=all')->assertOk()->assertDontSee('From an earlier review.');
    }
}
