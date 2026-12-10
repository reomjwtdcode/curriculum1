<?php

namespace Tests\Feature;

use App\Models\Cais\OadDetail;
use App\Models\Cais\SemesterComment;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Import\ImportStore;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;
use Tests\Fixtures\PublishesApprovedCurricula;
use Tests\TestCase;

/**
 * The Program of Study sent to CHED (the Contents Noted checklist) while a curriculum is Waiting for CHED
 * (docs/superpowers/specs/2026-11-24-program-of-study-versions-design.md).
 */
class ChedSubmissionDownloadTest extends TestCase
{
    use PublishesApprovedCurricula;

    private const HINT = 'BOR Resolution No. not entered yet by OAD. It prints as a blank.';

    private string $id;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        // Saved by the default Chair, who is assigned to BSIT.
        $this->id = app(ImportStore::class)->saveManual((string) Str::uuid(), 'owner', [
            'program' => 'bachelor-of-science-in-information-technology',
            'title' => 'CHED submission test', 'effectiveYear' => '', 'sourceReference' => '',
        ], [$this->bsitRow(), $this->bsitRow(['code' => 'IT 1200', 'title' => 'Programming 1', 'semester' => 2])]);
        $this->changeSavedRecord($this->id, ['approval_status' => 'awaiting_ched']);
    }

    private function url(?string $id = null): string
    {
        return '/curricula/'.($id ?? $this->id).'/download/ched-submission';
    }

    private function pdfText(): string
    {
        return (new Parser())->parseContent($this->get($this->url())->assertOk()->getContent())->getText();
    }

    /** PDF text with every run of whitespace as one space, so wrapped lines still match. */
    private static function flat(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    private function comment(int $year, int $semester, string $text): void
    {
        SemesterComment::create(['record_id' => $this->id, 'year_level' => $year, 'semester' => $semester, 'comment' => $text, 'updated_by' => '1']);
    }

    public function test_oloi_admin_and_assigned_chair_download_while_waiting_for_ched(): void
    {
        foreach ([Roles::OLOI_APPROVER, Roles::OAD_ADMIN, Roles::CHAIR, Roles::SUPER_ADMIN] as $role) {
            auth()->user()->syncRoles([$role]);
            $html = $this->get('/?curriculum='.$this->id.'&scope=all')->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<a class="button-download" href="[^"]+" download>\s*<svg[^>]*>.*?<\/svg>\s*Download for CHED submission \(PDF\)\s*<\/a>/s', $html);
            $response = $this->get($this->url())->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));
            $this->assertStringContainsString(
                'bachelor-of-science-in-information-technology-program-of-study-for-ched.pdf',
                $response->headers->get('Content-Disposition'),
            );
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
    }

    public function test_not_downloadable_at_any_other_status(): void
    {
        foreach ([Roles::OLOI_APPROVER, Roles::CHAIR] as $role) {
            auth()->user()->syncRoles([$role]);
            foreach (['draft', 'submitted', 'returned'] as $status) {
                $this->changeSavedRecord($this->id, ['approval_status' => $status]);
                // OLOI cannot open a draft at all (Dec 10, 2026): not found, like any curriculum it cannot see.
                $this->get($this->url())->assertStatus($role === Roles::OLOI_APPROVER && $status === 'draft' ? 404 : 403);
                $this->get('/?curriculum='.$this->id.'&scope=all')->assertDontSee('Download for CHED submission (PDF)');
            }
        }
        // Once approved, only the Final Version is downloaded.
        $this->changeSavedRecord($this->id, ['approval_status' => 'approved', 'is_proposal' => false, 'version' => 1]);
        $this->get($this->url())->assertForbidden();
    }

    public function test_chair_of_another_program_cannot_see_it(): void
    {
        auth()->user()->curriculumPrograms()->delete();
        $this->get($this->url())->assertNotFound();
        $this->get($this->url('manual-'.str_repeat('f', 64)))->assertNotFound();
        Auth::logout();
        $this->getJson($this->url())->assertUnauthorized();
    }

    public function test_semester_comments_print_in_their_note_rows(): void
    {
        $this->comment(1, 1, 'Moved IT 1100 here.');
        $this->comment(1, 2, 'Added IT 1200.');
        $text = self::flat($this->pdfText());
        $this->assertStringContainsString('NOTE: Moved IT 1100 here.', $text);
        $this->assertLessThan(strpos($text, 'Second Semester'), strpos($text, 'NOTE: Moved IT 1100 here.'));
        $this->assertGreaterThan(strpos($text, 'Second Semester'), strpos($text, 'NOTE: Added IT 1200.'));
        $this->assertStringNotContainsString('Contents Duly Noted', $text);
    }

    public function test_comment_markup_and_line_breaks_print_literally(): void
    {
        $this->comment(1, 1, "Line one <b>bold</b>\nLine two");
        $text = $this->pdfText();
        $this->assertMatchesRegularExpression('/Line one <b>bold<\/b>[ \t]*\R\s*Line two/u', $text);
    }

    public function test_mid_year_comment_prints_in_the_mid_year_table(): void
    {
        $subjects = $this->savedRecord($this->id)['subjects'];
        $this->changeSavedRecord($this->id, ['subjects' => [...$subjects, [...$subjects[0], 'code' => 'IT 1300', 'title' => 'Summer practicum', 'semester' => 3]]]);
        $this->comment(1, 3, 'Summer note.');
        $text = self::flat($this->pdfText());
        $this->assertStringContainsString('NOTE: Summer note.', $text);
        $this->assertLessThan(strpos($text, 'NOTE: Summer note.'), strpos($text, 'Mid Year/Summer'));
    }

    public function test_bor_number_prints_and_a_missing_one_shows_the_hint(): void
    {
        $this->get('/?curriculum='.$this->id.'&scope=all')->assertOk()->assertSee(self::HINT);
        $this->assertStringContainsString('BOR Res. No. __ - __', self::flat($this->pdfText()));

        OadDetail::create(['record_id' => $this->id, 'bor_resolution' => '43-2024']);
        $this->assertStringContainsString('BOR Res. No. 43-2024', self::flat($this->pdfText()));
        $this->get('/?curriculum='.$this->id.'&scope=all')->assertOk()->assertDontSee(self::HINT);
    }
}
