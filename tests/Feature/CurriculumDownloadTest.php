<?php

namespace Tests\Feature;

use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Import\ImportStore;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;
use Tests\TestCase;

class CurriculumDownloadTest extends TestCase
{
    private string $id;

    public function test_combined_pdf_reuses_outcome_statements_in_relationship_tables_with_dynamic_columns(): void
    {
        $items = [];
        for ($index = 1; $index <= 8; $index++) {
            $items[] = ['id' => (string) Str::uuid(), 'description' => 'Educational objective '.$index];
        }
        $sectionId = (string) Str::uuid();
        $this->record([
            'program_objectives' => ['number' => '3.1', 'title' => 'Program goals <b>literal</b>', 'introduction' => 'Years after graduation:',
                'outcome_introduction' => 'By graduation:', 'items' => $items,
                'sections' => [['id' => $sectionId, 'number' => '3.2.1', 'title' => 'Foundational outcomes <b>literal</b>']]],
            'program_outcomes' => [$sectionId => [['code' => 'c',
                'description' => 'Design and develop computing solutions.',
                'statement' => 'Work in multidisciplinary teams.', 'peo_ids' => [$items[0]['id'], $items[7]['id']]]]],
        ]);
        $page = $this->get('/?curriculum='.$this->id)->assertOk();
        $page->assertSee('3.1 Program goals <b>literal</b>')->assertSee('Educational objective 8')->assertSee('PEO 8')->assertSee('Work in multidisciplinary teams.')
            ->assertDontSee('Design and develop computing solutions.')->assertSee('Linked to PEO 8')
            ->assertSee('3.2.1 Foundational outcomes &lt;b&gt;literal&lt;/b&gt;', false)
            ->assertDontSee('Program outcomes common to ITE disciplines');
        $pdf = (new Parser())->parseContent($this->get('/curricula/'.$this->id.'/download')->assertOk()->getContent());
        $text = $pdf->getText();
        foreach (['3.1 Program goals <b>literal</b>', 'Educational objective 8', 'Work in multidisciplinary teams.', 'PEO 8', 'Computing & Society', '3.2.1 Foundational outcomes <b>literal</b>'] as $content) {
            $this->assertStringContainsString($content, $text);
        }
        $this->assertLessThan(strpos($text, 'Work in multidisciplinary teams.'), strpos($text, 'Educational objective 8'));
        $this->assertStringNotContainsString('Design and develop computing solutions.', $text);
        // Once in the statement list and again in each of the two PEO column groups.
        $this->assertSame(3, substr_count($text, 'Work in multidisciplinary teams.'));
        $this->assertLessThan(strpos($text, 'Computing & Society'), strrpos($text, 'Work in multidisciplinary teams.'));
        $pages = $pdf->getPages();
        $this->assertStringContainsString('Educational objective 1', $pages[0]->getText());
        $this->assertStringNotContainsString('Computing & Society', $pages[0]->getText());
        $relationshipPage = collect($pages)->search(fn ($page) => str_contains($page->getText(), 'PEO 8'));
        $checklistPage = collect($pages)->search(fn ($page) => str_contains($page->getText(), 'Computing & Society'));
        $this->assertNotFalse($relationshipPage);
        $this->assertGreaterThan($relationshipPage, $checklistPage);
        $this->assertStringContainsString('Program of Study', $pages[$checklistPage]->getText());
    }

    public function test_approved_pdf_includes_saved_outcomes_before_the_checklist_and_escapes_literal_markup(): void
    {
        $this->record(['program_outcomes' => [
            'all_programs' => [['code' => 'a', 'description' => 'Explain <b>literal content</b> & evidence.']],
            'ite_disciplines' => [['code' => 'a', 'description' => 'Analyze computing requirements.']],
            'program_specific' => [['code' => 'a', 'description' => 'Build information systems.']],
        ]]);
        $this->get('/?curriculum='.$this->id)->assertOk()->assertSee('Explain &lt;b&gt;literal content&lt;/b&gt; &amp; evidence.', false);
        $pdf = $this->get('/curricula/'.$this->id.'/download')->assertOk()->getContent();
        $text = (new Parser())->parseContent($pdf)->getText();
        foreach (['Explain <b>literal content</b> & evidence.', 'Analyze computing requirements.', 'Build information systems.'] as $description) {
            $this->assertStringContainsString($description, $text);
        }
        $this->assertLessThan(strpos($text, 'Computing & Society'), strpos($text, 'Build information systems.'));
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

    public function test_oloi_views_but_cannot_download(): void
    {
        auth()->user()->syncRoles([Roles::OLOI]);
        $this->get('/?curriculum='.$this->id)->assertOk()->assertSee('Computing &amp; Society', false)
            ->assertDontSee('Download Program of Study (PDF)');
        $this->get('/curricula/'.$this->id.'/download')->assertForbidden();
    }

    public function test_admin_and_chairs_download_the_program_of_study_and_see_the_action(): void
    {
        $this->record(['version' => 1]);
        foreach ([Roles::CHAIR, Roles::ADMIN] as $role) {
            auth()->user()->syncRoles([$role]);
            $this->get('/?curriculum='.$this->id)->assertOk()->assertSee('download>Download Program of Study (PDF)', false);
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
            $this->assertStringContainsString('Bachelor of Science in Information Technology', $text);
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
        foreach ([Roles::CHAIR, Roles::ADMIN, Roles::OLOI] as $role) {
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
        auth()->user()->syncRoles([Roles::OLOI]);
        $this->record(['removed_at' => now()->toIso8601String()]);
        $this->get('/curricula/'.$this->id.'/download')->assertNotFound();
        $this->get('/curricula/manual-'.str_repeat('f', 64).'/download')->assertNotFound();
        Auth::logout();
        $this->getJson('/curricula/'.$this->id.'/download')->assertUnauthorized();
    }

    public function test_multi_page_pdf_preserves_source_values_and_escapes_markup(): void
    {
        $row = $this->savedRecord($this->id)['subjects'][0];
        $rows = [];
        for ($i = 0; $i < 70; $i++) {
            $rows[] = [...$row, 'code' => 'IT '.(1100 + $i),
                'title' => 'Course '.$i.' <b>literal text</b>',
                'laboratory_units' => $i === 0 ? '' : '-',
                'prerequisites' => $i === 0 ? '' : '-'];
        }
        $this->record(['subjects' => $rows]);
        $response = $this->get('/curricula/'.$this->id.'/download')->assertOk();
        $pdf = (new Parser())->parseContent($response->getContent());
        $this->assertGreaterThan(1, count($pdf->getPages()));
        foreach ($pdf->getPages() as $page) {
            $this->assertStringContainsString('Bachelor of Science in Information Technology', $page->getText());
            $this->assertStringNotContainsString('Effective AY', $page->getText());
        }
        $this->assertStringContainsString('Course 69 <b>literal text</b>', $pdf->getText());
        $this->assertStringContainsString('210', $pdf->getText());
        $html = view('curriculum.shared.catalog.program-of-study-table', ['items' => collect($rows), 'total' => null])->render();
        $this->assertStringContainsString('&lt;b&gt;literal text&lt;/b&gt;', $html);
        $this->assertStringContainsString('<td class="units"></td>', $html);
        $this->assertStringContainsString('<td class="units">-</td>', $html);
    }

    public function test_pdf_footer_uses_recorded_year_and_major_without_template_placeholders(): void
    {
        $this->record(['effective_year' => '2026-2027', 'major_name' => 'Recorded major <literal>']);
        $pdf = (new Parser())->parseContent($this->get('/curricula/'.$this->id.'/download')->assertOk()->getContent());
        foreach ($pdf->getPages() as $page) {
            $this->assertStringContainsString('Recorded major <literal>, Effective AY 2026-2027', $page->getText());
            $this->assertStringNotContainsString('[Program Name]', $page->getText());
            $this->assertStringNotContainsString('[20xx]', $page->getText());
        }
    }
}
