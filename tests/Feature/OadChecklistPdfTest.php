<?php

namespace Tests\Feature;

use App\Models\Cais\OadDetail;
use App\Services\Curriculum\Access\Roles;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Tests\Fixtures\PublishesApprovedCurricula;
use Tests\TestCase;

class OadChecklistPdfTest extends TestCase
{
    use PublishesApprovedCurricula;

    private const FORM_CODE = 'ACA.OAD.YYY.F.183 (Revision No. 0; August 12, 2024)';

    private const FOOTER = 'Not valid without seal or with erasure or alteration.';

    private string $id;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->id = $this->publishApproved($this->rows());
    }

    private function rows(int $extra = 0): array
    {
        $rows = [
            $this->bsitRow(),
            $this->bsitRow(['code' => 'NSTP 1100', 'title' => 'National Service Training Program I', 'prerequisites' => 'NONE']),
        ];
        for ($i = 0; $i < $extra; $i++) {
            $rows[] = $this->bsitRow(['code' => 'IT '.(2000 + $i), 'title' => 'Course '.$i, 'semester' => 2]);
        }
        $rows[] = $this->bsitRow(['code' => 'ITELEC 4111', 'title' => 'Blockchain Technology', 'entry_type' => 'Elective option',
            'elective_group' => 'MAJOR IN SOFTWARE SYSTEMS', 'year_level' => null, 'semester' => null, 'prerequisites' => 'COMSCI 3100']);

        return $rows;
    }

    private function oadPdf(?string $id = null): \Smalot\PdfParser\Document
    {
        $response = $this->get('/curricula/'.($id ?? $this->id).'/download/oad-checklist')->assertOk();

        return (new Parser())->parseContent($response->getContent());
    }

    public function test_chair_admins_and_oloi_approver_download_the_oad_checklist(): void
    {
        foreach ([Roles::CHAIR, Roles::OAD_ADMIN, Roles::OLOI_APPROVER, Roles::SUPER_ADMIN] as $role) {
            auth()->user()->syncRoles([$role]);
            $html = $this->get('/?curriculum='.$this->id)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<a class="button-download" href="[^"]+" download>\s*<svg[^>]*>.*?<\/svg>\s*Download OAD Checklist \(PDF\)\s*<\/a>/s', $html);
            $response = $this->get('/curricula/'.$this->id.'/download/oad-checklist')->assertOk()
                ->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringContainsString(
                'attachment; filename="bachelor-of-science-in-information-technology-v1-oad-checklist.pdf"',
                $response->headers->get('Content-Disposition'),
            );
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertStringStartsWith('%PDF-', $response->getContent());
        }
    }

    public function test_oloi_viewer_cannot_download_the_oad_checklist(): void
    {
        auth()->user()->syncRoles([Roles::OLOI_VIEWER]);
        $this->get('/?curriculum='.$this->id)->assertOk()->assertDontSee('Download OAD Checklist (PDF)');
        $this->get('/curricula/'.$this->id.'/download/oad-checklist')->assertForbidden();
    }

    public function test_unapproved_unknown_and_guest_requests_are_refused(): void
    {
        $draft = app(\App\Services\Curriculum\Import\ImportStore::class)->saveManual((string) \Illuminate\Support\Str::uuid(), 'owner', [
            'program' => 'bachelor-of-science-in-information-technology',
            'title' => 'Draft', 'effectiveYear' => '', 'sourceReference' => '',
        ], [$this->bsitRow()]);
        $this->assertContains($this->get('/curricula/'.$draft.'/download/oad-checklist')->status(), [403, 404]);
        $this->get('/curricula/manual-'.str_repeat('f', 64).'/download/oad-checklist')->assertNotFound();
        \Illuminate\Support\Facades\Auth::logout();
        $this->getJson('/curricula/'.$this->id.'/download/oad-checklist')->assertUnauthorized();
    }

    public function test_pending_details_print_placeholders(): void
    {
        $pdf = $this->oadPdf();
        $text = $pdf->getText();
        foreach (['Republic of the Philippines', 'CENTRAL LUZON STATE UNIVERSITY', 'OFFICE OF ADMISSIONS',
            'CHECKLIST - BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY',
            'BOR Res. No. ________; Effective SY ________', 'FIRST YEAR', 'First Semester', 'Grade', 'Prerequisite',
            'Records-in-Charge', 'TOTAL NO. OF SUBJECTS PASSED', 'GRADE POINT AVERAGE', 'Rechecked:',
            'List of Professional Electives', 'MAJOR IN SOFTWARE SYSTEMS', 'Blockchain Technology'] as $content) {
            $this->assertStringContainsString($content, $text);
        }
        foreach ($pdf->getPages() as $page) {
            $this->assertStringContainsString('Form code pending', $page->getText());
            $this->assertStringContainsString(self::FOOTER, $page->getText());
        }
    }

    public function test_saved_details_print_and_markup_stays_literal(): void
    {
        $this->changeSavedRecord($this->id, ['effective_year' => '2024-2025']);
        OadDetail::create(['record_id' => $this->id, 'bor_resolution' => '<b>43</b>-2024', 'form_code' => self::FORM_CODE]);
        $pdf = $this->oadPdf();
        $this->assertStringContainsString('BOR Res. No. <b>43</b>-2024; Effective SY 2024-2025', $pdf->getText());
        $this->assertStringNotContainsString('Form code pending', $pdf->getText());
        foreach ($pdf->getPages() as $page) {
            $this->assertStringContainsString(self::FORM_CODE, $page->getText());
        }
    }

    public function test_nstp_is_bracketed_and_excluded_but_program_of_study_still_counts_it(): void
    {
        $text = $this->oadPdf()->getText();
        $this->assertStringContainsString('[3]', $text);
        $this->assertStringContainsString('Total No. of Units: 3', $text);
        $programOfStudy = (new Parser())->parseContent(
            $this->get('/curricula/'.$this->id.'/download')->assertOk()->getContent()
        )->getText();
        $this->assertStringNotContainsString('[3]', $programOfStudy);
        $this->assertMatchesRegularExpression('/Total\s+6/', $programOfStudy);
    }

    public function test_long_form_code_wraps_beside_the_validity_note(): void
    {
        $frame = app(\App\Services\Curriculum\Export\OadPageFrame::class);
        $pdf = app(\App\Services\Curriculum\Export\PdfSupport::class)->dompdf();
        $code = 'ACA.OAD.YYY.F.183 (Revision No. 12; August 12, 2024) '.str_repeat('Long revision note ', 7);
        $lines = $frame->footerLines($pdf, $code);
        $this->assertGreaterThan(1, count($lines));
        $this->assertSame(preg_replace('/\s+/', ' ', trim($code)), implode(' ', $lines));
        $metrics = $pdf->getFontMetrics();
        $font = $frame->footerFont($pdf);
        foreach ($lines as $line) {
            $this->assertLessThanOrEqual($frame->formCodeWidth($pdf), $metrics->getTextWidth($line, $font, 7));
        }
        $this->assertSame(['Form code pending'], $frame->footerLines($pdf, null));

        OadDetail::create(['record_id' => $this->id, 'bor_resolution' => '1', 'form_code' => $code]);
        foreach ($this->oadPdf()->getPages() as $page) {
            $this->assertStringContainsString($lines[0], $page->getText());
            $this->assertStringContainsString(end($lines), $page->getText());
        }
    }

    public function test_markup_in_the_form_code_prints_literally_in_the_footer(): void
    {
        OadDetail::create(['record_id' => $this->id, 'form_code' => '<i>F</i> & 183']);
        foreach ($this->oadPdf()->getPages() as $page) {
            $this->assertStringContainsString('<i>F</i> & 183', $page->getText());
        }
    }

    public function test_unassigned_chair_gets_404(): void
    {
        auth()->user()->curriculumPrograms()->delete();
        $this->get('/curricula/'.$this->id.'/download/oad-checklist')->assertNotFound();
    }

    public function test_oad_checklist_uses_arimo_and_program_of_study_uses_libre_franklin(): void
    {
        $fonts = fn ($pdf) => implode(' ', array_map(fn ($font) => $font->getName(), $pdf->getFonts()));
        $oad = $fonts($this->oadPdf());
        $this->assertStringContainsString('Arimo', $oad);
        $this->assertStringNotContainsString('DejaVu', $oad);
        $this->assertStringContainsString('Muñoz', $this->oadPdf()->getText());
        // The Program of Study templates use Libre Franklin throughout.
        $programOfStudy = $fonts((new Parser())->parseContent($this->get('/curricula/'.$this->id.'/download')->assertOk()->getContent()));
        $this->assertStringContainsString('LibreFranklin', $programOfStudy);
        $this->assertStringNotContainsString('DejaVu', $programOfStudy);
        $this->assertStringNotContainsString('Arimo', $programOfStudy);
    }

    public function test_name_and_prepared_by_block_is_on_page_one_only(): void
    {
        $pages = $this->oadPdf($this->publishApproved($this->rows(70)))->getPages();
        $this->assertGreaterThan(1, count($pages));
        foreach (['Name:', 'Total No. of Units: 213', 'Prepared by:', 'Records-in-Charge'] as $text) {
            $this->assertStringContainsString($text, $pages[0]->getText());
        }
        foreach (array_slice($pages, 1) as $page) {
            foreach (['Name:', 'Total No. of Units', 'Prepared by:', 'Records-in-Charge'] as $text) {
                $this->assertStringNotContainsString($text, $page->getText());
            }
        }
        $last = end($pages)->getText();
        $this->assertStringContainsString('TOTAL NO. OF SUBJECTS PASSED', $last);
        $this->assertStringContainsString('Rechecked:', $last);
    }

    public function test_one_page_checklist_still_has_the_block_once(): void
    {
        $text = $this->oadPdf()->getText();
        $this->assertSame(1, substr_count($text, 'Records-in-Charge'));
        $this->assertSame(1, substr_count($text, 'Prepared by:'));
    }

    public function test_major_prints_under_the_title(): void
    {
        $this->changeSavedRecord($this->id, ['major_name' => 'Network Systems']);
        $this->assertStringContainsString('MAJOR IN NETWORK SYSTEMS', $this->oadPdf()->getText());
    }

    public function test_long_checklists_repeat_the_footer_on_every_page(): void
    {
        $id = $this->publishApproved($this->rows(70));
        $pdf = $this->oadPdf($id);
        $this->assertGreaterThan(1, count($pdf->getPages()));
        foreach ($pdf->getPages() as $page) {
            $this->assertStringContainsString(self::FOOTER, $page->getText());
        }
        $this->assertStringContainsString('Total No. of Units: 213', $pdf->getText());
    }
}
