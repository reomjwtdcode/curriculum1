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

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['curriculum_publication.catalog' => false]);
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
        $path = 'curriculum-imports/records/'.$this->id.'.json';
        $record = json_decode(Storage::disk('local')->get($path), true);
        Storage::disk('local')->put($path, json_encode([...$record, ...$changes]));
    }

    public function test_all_roles_download_approved_curricula_and_see_the_action(): void
    {
        foreach ([Roles::CHAIR, Roles::ADMIN, Roles::OLOI] as $role) {
            auth()->user()->syncRoles([$role]);
            $this->get('/?curriculum='.$this->id)->assertOk()->assertSee('download>Download checklist (PDF)', false);
            $response = $this->get('/curricula/'.$this->id.'/download')->assertOk()
                ->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));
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
                $this->get('/?curriculum='.$this->id)->assertDontSee('Download checklist (PDF)');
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
        $path = 'curriculum-imports/records/'.$this->id.'.json';
        $record = json_decode(Storage::disk('local')->get($path), true);
        $row = $record['subjects'][0];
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
        $this->assertStringContainsString('Course 69 <b>literal text</b>', $pdf->getText());
        $this->assertStringContainsString('210', $pdf->getText());
        $html = view('curriculum.shared.catalog.pdf-table', ['items' => collect($rows), 'total' => null])->render();
        $this->assertStringContainsString('&lt;b&gt;literal text&lt;/b&gt;', $html);
        $this->assertStringContainsString('<td class="units"></td>', $html);
        $this->assertStringContainsString('<td class="units">-</td>', $html);
    }
}
