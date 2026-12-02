<?php

namespace Tests\Feature;

use App\Models\Cais\OadDetail;
use App\Models\Cais\SemesterComment;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Import\ImportStore;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Smalot\PdfParser\Document;
use Smalot\PdfParser\Parser;
use Tests\TestCase;

class CurriculumDownloadTest extends TestCase
{
    private string $id;

    /** The downloaded Final Version, parsed. */
    private function pdf(): Document
    {
        return (new Parser())->parseContent($this->get('/curricula/'.$this->id.'/download')->assertOk()->getContent());
    }

    /** PDF text with every run of whitespace as one space, so wrapped heading lines still match. */
    private static function flat(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    public function test_final_version_follows_the_template_heading(): void
    {
        $this->record(['effective_year' => '2026-2027', 'major_name' => 'Recorded major']);
        OadDetail::create(['record_id' => $this->id, 'bor_resolution' => '43-2024', 'ched_noted_on' => '2026-11-20']);
        $first = self::flat($this->pdf()->getPages()[0]->getText());
        foreach ([
            'OFFICE OF THE VICE PRESIDENT FOR ACADEMIC AFFAIRS', 'PROGRAM OF STUDY FOR',
            'BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY', 'MAJOR IN RECORDED MAJOR', 'BOR Res. No. 43-2024',
            'Contents Duly Noted by the Commission on Higher Education (CHED) on 11-20-2026,', 'Effective AY 2026-2027',
        ] as $line) {
            $this->assertStringContainsString($line, $first);
        }
    }

    public function test_final_version_prints_template_blanks_for_missing_values(): void
    {
        $text = self::flat($this->pdf()->getText());
        $this->assertStringContainsString('BOR Res. No. __ - __', $text);
        $this->assertStringContainsString('(CHED) on __________,', $text);
        $this->assertStringContainsString('Effective AY __________', $text);
    }

    public function test_final_version_has_no_program_components_and_blank_notes(): void
    {
        $peo = (string) Str::uuid();
        $this->record([
            'program_objectives' => ['introduction' => '', 'outcome_introduction' => '', 'items' => [['id' => $peo, 'description' => 'Educational objective 8']]],
            'program_outcomes' => ['program_specific' => [['code' => 'a', 'description' => 'Design solutions.',
                'statement' => 'Work in multidisciplinary teams.', 'peo_ids' => [$peo]]]],
        ]);
        SemesterComment::create(['record_id' => $this->id, 'year_level' => 1, 'semester' => 1, 'comment' => 'Moved IT 1100 here.', 'updated_by' => '1']);
        $text = self::flat($this->pdf()->getText());
        foreach (['Educational objective 8', 'Work in multidisciplinary teams.', 'Moved IT 1100 here.'] as $absent) {
            $this->assertStringNotContainsString($absent, $text);
        }
        $this->assertStringContainsString('NOTE:', $text);
    }

    public function test_footer_prints_the_form_code_and_page_numbers_on_every_page(): void
    {
        $this->record(['subjects' => $this->manyRows(70)]);
        $pages = $this->pdf()->getPages();
        $this->assertGreaterThan(1, count($pages));
        foreach ($pages as $index => $page) {
            $text = self::flat($page->getText());
            $this->assertStringContainsString('ACA.XXX.YYY.F.00X (Revision No. X; MM DD, YYYY)', $text);
            $this->assertStringContainsString('Page '.($index + 1).' of '.count($pages), $text);
        }
    }

    /** A server set up from .env.example may have the key with no value: the footer still gets the placeholder. */
    public function test_an_empty_form_code_setting_falls_back_to_the_template_placeholder(): void
    {
        $key = 'CURRICULUM_PROGRAM_OF_STUDY_FORM_CODE';
        $_ENV[$key] = $_SERVER[$key] = '';
        putenv($key.'=');
        try {
            $config = require config_path('curriculum.php');
        } finally {
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);
        }
        $this->assertSame('ACA.XXX.YYY.F.00X (Revision No. X; MM DD, YYYY)', $config['program_of_study_form_code']);
    }

    public function test_long_form_code_wraps_beside_the_page_number(): void
    {
        $words = array_map(fn ($index) => 'Code'.$index, range(1, 45));
        config(['curriculum.program_of_study_form_code' => implode(' ', $words)]);
        $text = self::flat($this->pdf()->getPages()[0]->getText());
        foreach ($words as $word) {
            $this->assertStringContainsString($word.' ', $text.' ');
        }
        $this->assertStringContainsString('Page 1 of 1', $text);
    }

    public function test_long_program_and_major_names_print_in_full(): void
    {
        $major = trim(str_repeat('Long major name ', 10));
        $this->record(['major_name' => $major]);
        $this->assertStringContainsString('MAJOR IN '.mb_strtoupper($major), self::flat($this->pdf()->getText()));
    }

    /** @return list<array> $count first-year, first-semester rows with literal markup in their titles */
    private function manyRows(int $count): array
    {
        $row = $this->savedRecord($this->id)['subjects'][0];
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $rows[] = [...$row, 'code' => 'IT '.(1100 + $i),
                'title' => 'Course '.$i.' <b>literal text</b>',
                'laboratory_units' => $i === 0 ? '' : '-',
                'prerequisites' => $i === 0 ? '' : '-'];
        }

        return $rows;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $row = [
            'code' => 'IT 1100', 'title' => 'Computing & Society', 'units' => '3',
            'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => '-',
            'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
            'elective_group' => '', 'source_page' => null,
        ];
        $this->id = app(ImportStore::class)->saveManual((string) Str::uuid(), 'owner', [
            'program' => 'bachelor-of-science-in-information-technology',
            'title' => 'Approved checklist test', 'effectiveYear' => '', 'sourceReference' => '',
        ], [$row, [...$row, 'code' => 'ITELEC 4100', 'title' => 'Elective choice',
            'entry_type' => 'Elective option', 'elective_group' => 'Professional electives',
            'specialization' => 'Software', 'year_level' => null, 'semester' => null]]);
        $this->record(['approval_status' => 'approved', 'is_proposal' => false]);
    }

    private function record(array $changes): void
    {
        $this->changeSavedRecord($this->id, $changes);
    }

    public function test_oloi_viewer_views_but_cannot_download(): void
    {
        auth()->user()->syncRoles([Roles::OLOI_VIEWER]);
        $this->get('/?curriculum='.$this->id)->assertOk()->assertSee('Computing &amp; Society', false)
            ->assertDontSee('Download Program of Study (PDF)');
        $this->get('/curricula/'.$this->id.'/download')->assertForbidden();
    }

    public function test_admins_oloi_approver_and_chairs_download_the_program_of_study_and_see_the_action(): void
    {
        $this->record(['version' => 1]);
        foreach ([Roles::CHAIR, Roles::OAD_ADMIN, Roles::OLOI_APPROVER, Roles::SUPER_ADMIN] as $role) {
            auth()->user()->syncRoles([$role]);
            $html = $this->get('/?curriculum='.$this->id)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<a class="button-download" href="[^"]+" download>\s*<svg[^>]*>.*?<\/svg>\s*Download Program of Study \(PDF\)\s*<\/a>/s', $html);
            $response = $this->get('/curricula/'.$this->id.'/download')->assertOk()
                ->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));
            $this->assertStringContainsString(
                'bachelor-of-science-in-information-technology-v1-program-of-study.pdf',
                $response->headers->get('Content-Disposition'),
            );
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertStringStartsWith('%PDF-', $response->getContent());
            $text = (new Parser())->parseContent($response->getContent())->getText();
            $this->assertStringContainsString('Computing & Society', $text);
            $this->assertStringContainsString('Elective choice', $text);
            $this->assertStringContainsString('BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY', $text);
            $this->assertStringContainsString('ELECTIVE COURSES', $text);
            $this->assertStringNotContainsString('Checklist total:', $text);
            $this->assertStringNotContainsString('Effective year:', $text);
            $this->assertStringNotContainsString('Blank cells and dashes', $text);
            $this->assertStringContainsString('SOFTWARE', $text);
            $this->assertStringContainsString('First Year', $text);
            $this->assertStringContainsString('First Semester', $text);
            $this->assertStringContainsString('No. of Units', $text);
        }
    }

    public function test_unapproved_records_and_proposals_are_never_downloadable(): void
    {
        foreach ([Roles::CHAIR, Roles::OAD_ADMIN, Roles::OLOI_APPROVER] as $role) {
            auth()->user()->syncRoles([$role]);
            foreach (['draft', 'submitted', 'returned'] as $status) {
                $this->record(['approval_status' => $status]);
                $response = $this->get('/curricula/'.$this->id.'/download');
                $this->assertContains($response->status(), [403, 404]);
                $this->get('/?curriculum='.$this->id)->assertDontSee('Download Program of Study (PDF)');
            }
        }
        $this->record(['approval_status' => 'approved', 'is_proposal' => true]);
        $this->get('/curricula/'.$this->id.'/download')->assertForbidden();
    }

    public function test_scope_removed_records_missing_records_and_guests_are_denied(): void
    {
        auth()->user()->curriculumPrograms()->delete();
        $this->get('/curricula/'.$this->id.'/download')->assertNotFound();
        auth()->user()->syncRoles([Roles::OLOI_APPROVER]);
        $this->record(['removed_at' => now()->toIso8601String()]);
        $this->get('/curricula/'.$this->id.'/download')->assertNotFound();
        $this->get('/curricula/manual-'.str_repeat('f', 64).'/download')->assertNotFound();
        Auth::logout();
        $this->getJson('/curricula/'.$this->id.'/download')->assertUnauthorized();
    }

    public function test_multi_page_pdf_preserves_source_values_and_escapes_markup(): void
    {
        $rows = $this->manyRows(70);
        $this->record(['subjects' => $rows]);
        $pdf = $this->pdf();
        $this->assertGreaterThan(1, count($pdf->getPages()));
        foreach ($pdf->getPages() as $page) {
            // The column headers repeat on every page a semester's table continues on.
            $this->assertStringContainsString('Catalogue', $page->getText());
        }
        // At the template's 10pt a long title may wrap inside its cell.
        $this->assertStringContainsString('Course 69 <b>literal text</b>', self::flat($pdf->getText()));
        $this->assertStringContainsString('210', $pdf->getText());
        $html = view('curriculum.shared.catalog.program-of-study-table', ['items' => collect($rows), 'total' => null])->render();
        $this->assertStringContainsString('&lt;b&gt;literal text&lt;/b&gt;', $html);
        $this->assertStringContainsString('<td class="units"></td>', $html);
        $this->assertStringContainsString('<td class="units">-</td>', $html);
    }
}
