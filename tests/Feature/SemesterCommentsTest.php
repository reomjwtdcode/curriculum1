<?php

namespace Tests\Feature;

use App\Models\Cais\ChangeLogEntry;
use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\SemesterComment;
use App\Models\User;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\ChangeLog\ChangeLog;
use App\Services\Curriculum\Validation\CourseIdentity;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Tests\Fixtures\PublishesApprovedCurricula;
use Tests\TestCase;

/** The Department Chair's comments on the semesters of a returned curriculum (MD/30_Semester_Comments.md). */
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

    /** Saves one real checklist change through the editor (a comment alone is not a correction). */
    private function saveCorrection(string $id, string $title): string
    {
        $page = $this->get('/curricula/create')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $record = $this->savedRecord($id);
        $rows = app(CourseIdentity::class)->editorRows($id, $record['subjects']);
        $rows[0]['title'] = $title;

        return $this->postJson('/curricula/'.$id.'/revisions', [
            'draftToken' => $page->viewData('draftToken'), 'title' => 'BSIT 2024', 'effectiveYear' => '',
            'rows' => $rows, 'expectedRevision' => $record['edit_count'] ?? 0, 'reviewed' => true,
        ])->assertOk()->json('data.id');
    }

    private function pdfText(string $url): string
    {
        return (new Parser())->parseContent($this->get($url)->assertOk()->getContent())->getText();
    }

    public function test_the_chair_comments_while_returned_and_comments_stay_out_of_the_final_pdfs(): void
    {
        $chair = auth()->user();
        $id = $this->submittableDraft([$this->bsitRow(), $this->bsitRow(['code' => 'IT 1200', 'title' => 'Programming 1', 'semester' => 2])]);
        $this->comment($id, 1, 1, 'Too early.')->assertForbidden();
        $this->get('/?curriculum='.$id.'&scope=all')->assertOk()->assertDontSee('Add comment');

        $this->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'submit'])->assertSessionHasNoErrors();
        $oloi = $this->user(Roles::OLOI, 'Olivia OLOI');
        $this->actingAs($oloi)->post('/curricula/'.$id.'/approval', [
            'confirmed' => true, 'action' => 'return-ched', 'remarks' => 'CHED asks about the units.',
        ])->assertSessionHasNoErrors();

        // Returned: the Chair adds, changes and removes comments.
        $this->actingAs($chair)->get('/?curriculum='.$id.'&scope=all')->assertOk()->assertSee('Add comment');
        $this->comment($id, 1, 1, 'First draft of the comment.')->assertStatus(303)->assertSessionHas('curriculum-success', 'Semester comment saved.');
        $this->comment($id, 1, 1, '  '.self::COMMENT.'  ')->assertStatus(303);
        $this->comment($id, 1, 2, 'Temporary.')->assertStatus(303);
        $this->comment($id, 1, 2, '')->assertStatus(303)->assertSessionHas('curriculum-success', 'Semester comment removed.');
        $this->assertSame([self::COMMENT], SemesterComment::where('record_id', $id)->pluck('comment')->all());
        $this->get('/?curriculum='.$id.'&scope=all')->assertOk()
            ->assertSee("Department Chair's comment", false)->assertSee(self::COMMENT)->assertSee('Edit comment');

        // Refused: a semester without subjects, a too-long comment, OLOI, and a Chair of another program.
        $this->comment($id, 2, 1, 'No such semester.')->assertSessionHasErrors('semester');
        $this->comment($id, 1, 1, str_repeat('x', 2001))->assertSessionHasErrors('comment');
        $this->actingAs($oloi)->comment($id, 1, 1, 'OLOI may not.')->assertForbidden();
        $other = $this->user(Roles::CHAIR, 'Other chair');
        $other->curriculumPrograms()->create(['program_key' => 'bachelor-of-science-in-agriculture']);
        $this->actingAs($other)->comment($id, 1, 1, 'Not my program.')->assertForbidden();
        $this->assertSame([self::COMMENT], SemesterComment::where('record_id', $id)->pluck('comment')->all());

        // The change log keeps the Chair's words.
        $lines = app(ChangeLog::class)->forSeries($id)->all();
        $this->assertSame(
            ['Semester comment removed', 'Semester comment added', 'Semester comment changed', 'Semester comment added'],
            array_slice(array_column($lines, 'change'), 0, 4),
        );
        $this->assertSame(['Year 1, Second Semester.'], $lines[0]['details']);
        $this->assertSame(['Year 1, First Semester: "'.self::COMMENT.'"'], $lines[2]['details']);

        // A comment is not a correction: resubmitting still needs a saved change to the checklist.
        $this->actingAs($chair)->postJson('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'submit'])
            ->assertUnprocessable()->assertJsonValidationErrors('approval');
        $this->saveCorrection($id, 'Computing and Society');
        $this->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'submit'])->assertSessionHasNoErrors();

        // Locked after resubmission; OLOI sees the comment, read-only, until the final approval.
        $this->comment($id, 1, 1, 'Changed after submitting.')->assertForbidden();
        $this->actingAs($oloi)->get('/?curriculum='.$id.'&scope=all')->assertOk()->assertSee(self::COMMENT)->assertDontSee('Edit comment');
        $this->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'approve-oloi'])->assertSessionHasNoErrors();
        $this->get('/?curriculum='.$id.'&scope=all')->assertOk()->assertSee(self::COMMENT);
        config(['curriculum_publication.enabled' => true]);
        $this->post('/curricula/'.$id.'/approval', ['confirmed' => true, 'action' => 'approve'])->assertSessionHasNoErrors();

        // Approved: kept in the database, hidden on the page, never on the Program of Study or OAD Checklist.
        $this->assertSame(1, SemesterComment::where('record_id', $id)->count());
        $this->actingAs($chair)->get('/?curriculum='.$id.'&scope=all')->assertOk()->assertDontSee(self::COMMENT)->assertDontSee('Add comment');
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
        $this->get('/?curriculum='.$proposalId.'&scope=all')->assertOk()->assertSee(self::COMMENT)->assertDontSee('Edit comment');
        $this->assertSame(1, ChangeLogEntry::where('action', ChangeLog::SEMESTER_COMMENT)->count(), 'Copying is not a new comment.');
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
