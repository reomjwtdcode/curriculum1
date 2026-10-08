<?php

namespace Tests\Feature;

use App\Livewire\CurriculumImport;
use App\Services\Curriculum\CatalogExplorer;
use App\Services\Curriculum\CatalogRepository;
use App\Services\Curriculum\CurriculumImportStore;
use App\Services\Curriculum\ProgramOfStudyExtractor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CurriculumImportTest extends TestCase {
    private const BSIT = 'bachelor-of-science-in-information-technology';
    private const AGRICULTURE = 'bachelor-of-science-in-agriculture';

    protected function setUp(): void {
        parent::setUp();
        Storage::fake('local');
        Cache::flush();
    }

    private function extraction(): array {
        return [
            'pages' => [2], 'page_count' => 3, 'semester_totals' => [], 'review_notes' => [], 'source_rows' => [],
            'subjects' => [[
                'code' => 'TEST 101', 'title' => 'Original  Title', 'units' => 3,
                'lecture_units' => '3', 'laboratory_units' => '', 'prerequisites' => '-',
                'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
                'elective_group' => null, 'source_page' => 2,
            ]],
        ];
    }

    private function pdf(string $content = 'first'): UploadedFile {
        return UploadedFile::fake()->createWithContent('curriculum.pdf', "%PDF-1.4\n".$content);
    }

    private function metadata(string $program = self::BSIT): array {
        return ['program' => $program, 'title' => 'Uploaded curriculum', 'effectiveYear' => '', 'startPage' => '', 'endPage' => ''];
    }

    public function test_multiple_programs_and_new_uploads_join_one_catalog_as_version_one(): void {
        $this->mock(ProgramOfStudyExtractor::class)->shouldReceive('extract')->times(3)->andReturn($this->extraction());
        $store = app(CurriculumImportStore::class);
        $ids = [];
        foreach ([self::BSIT, self::AGRICULTURE, self::BSIT] as $index => $program) {
            $preview = $store->preview($this->pdf((string) $index), $this->metadata($program), 'owner');
            $ids[] = $store->save($preview['token'], 'owner', $preview['subjects']);
        }
        $data = app(CatalogExplorer::class)->decorate(app(CatalogRepository::class)->load());
        $imported = collect($data['curricula'])->whereIn('id', $ids);
        $this->assertCount(3, $imported);
        $this->assertSame([1], $imported->pluck('version')->unique()->values()->all());
        $this->assertSame([true], $imported->pluck('is_latest')->unique()->values()->all());
        $this->assertSame([null], $imported->pluck('effective_year')->unique()->values()->all());
        $this->assertSame([self::AGRICULTURE, self::BSIT], $imported->pluck('program_id')->unique()->values()->sort()->values()->all());
        $row = collect($data['subjects'])->firstWhere('curriculum_id', $ids[0]);
        $this->assertSame('Original  Title', $row['title']);
        $this->assertSame('', $row['laboratory_units']);
        $this->assertSame('-', $row['prerequisites']);
        $this->get('/?curriculum='.$ids[1])->assertOk()->assertSee('Bachelor of Science in Agriculture')->assertSee('Original  Title');
        Storage::disk('local')->assertExists('curriculum-imports/sources/'.$ids[0].'.pdf');
    }

    public function test_save_is_idempotent_and_duplicate_pdf_for_a_program_is_rejected(): void {
        $this->mock(ProgramOfStudyExtractor::class)->shouldReceive('extract')->once()->andReturn($this->extraction());
        $store = app(CurriculumImportStore::class);
        $preview = $store->preview($this->pdf(), $this->metadata(), 'owner');
        $id = $store->save($preview['token'], 'owner', $preview['subjects']);
        $this->assertSame($id, $store->save($preview['token'], 'owner', $preview['subjects']));
        $this->assertCount(1, Storage::disk('local')->files('curriculum-imports/records'));
        $this->expectException(ValidationException::class);
        $store->preview($this->pdf(), $this->metadata(), 'owner');
    }

    public function test_review_edit_and_save_workflow_preserves_values_and_requires_confirmation(): void {
        $this->mock(ProgramOfStudyExtractor::class)->shouldReceive('extract')->once()->andReturn($this->extraction());
        $component = Livewire::test(CurriculumImport::class)
            ->set('program', self::BSIT)->set('title', 'My curriculum')->set('pdf', $this->pdf())
            ->call('extractChecklist')->assertHasNoErrors()->assertSee('2. Review the extracted checklist')
            ->assertSet('rows.0.laboratory_units', '')
            ->set('rows.0.title', 'Reviewed  title')->call('saveImport')->assertHasErrors('reviewed')
            ->set('reviewed', true)->call('saveImport')->assertHasNoErrors();
        $catalog = app(CatalogRepository::class)->load();
        $imported = collect($catalog['curricula'])->firstWhere('imported', true);
        $this->assertNotNull($imported);
        $component->assertRedirect('/?curriculum='.$imported['id']);
        $this->assertSame('Reviewed  title', collect($catalog['subjects'])->firstWhere('curriculum_id', $imported['id'])['title']);
    }

    public function test_changing_program_invalidates_the_extracted_preview(): void {
        $this->mock(ProgramOfStudyExtractor::class)->shouldReceive('extract')->once()->andReturn($this->extraction());
        Livewire::test(CurriculumImport::class)
            ->set('program', self::BSIT)->set('title', 'My curriculum')->set('pdf', $this->pdf())
            ->call('extractChecklist')->assertHasNoErrors()
            ->set('program', self::AGRICULTURE)->assertSet('draftToken', null)->assertSet('rows', [])
            ->set('reviewed', true)->call('saveImport')->assertHasErrors('pdf');
        $this->assertSame([], Storage::disk('local')->files('curriculum-imports/records'));
    }

    public function test_invalid_inputs_and_rows_are_rejected_without_persisting_records(): void {
        Livewire::test(CurriculumImport::class)
            ->set('program', 'invented')->set('title', 'Curriculum')
            ->set('pdf', UploadedFile::fake()->createWithContent('invalid.pdf', 'not a pdf')->mimeType('text/plain'))
            ->call('extractChecklist')->assertHasErrors(['program', 'pdf']);
        $this->mock(ProgramOfStudyExtractor::class)->shouldReceive('extract')->once()->andReturn($this->extraction());
        Livewire::test(CurriculumImport::class)
            ->set('program', self::BSIT)->set('title', 'My curriculum')->set('pdf', $this->pdf())
            ->set('startPage', 3)->set('endPage', 1)->call('extractChecklist')->assertHasErrors('endPage')
            ->set('startPage', '')->set('endPage', '')->call('extractChecklist')->assertHasNoErrors()
            ->set('rows.0.units', -1)->set('rows.0.year_level', '')->set('rows.0.source_page', 99)
            ->set('reviewed', true)->call('saveImport')->assertHasErrors(['rows.0.units', 'rows.0.source_page']);
        $this->assertSame([], Storage::disk('local')->files('curriculum-imports/records'));
    }

    public function test_draft_owner_and_expiry_are_checked(): void {
        $this->mock(ProgramOfStudyExtractor::class)->shouldReceive('extract')->once()->andReturn($this->extraction());
        $store = app(CurriculumImportStore::class);
        $preview = $store->preview($this->pdf(), $this->metadata(), 'owner');
        try {
            $store->save($preview['token'], 'another owner', $preview['subjects']);
            $this->fail('A different session must not save the draft.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('pdf', $exception->errors());
        }
        Cache::forget('curriculum-import:'.$preview['token']);
        $this->expectException(ValidationException::class);
        $store->save($preview['token'], 'owner', $preview['subjects']);
    }

    public function test_unexpected_extraction_failure_is_safe_and_does_not_publish_a_curriculum(): void {
        $this->mock(ProgramOfStudyExtractor::class)->shouldReceive('extract')->once()->andThrow(new \RuntimeException('private path'));
        Log::shouldReceive('error')->once()->with('Curriculum extraction failed.', ['exception' => 'RuntimeException']);
        Livewire::test(CurriculumImport::class)
            ->set('program', self::BSIT)->set('title', 'My curriculum')->set('pdf', $this->pdf())
            ->call('extractChecklist')->assertHasErrors('pdf')->assertDontSee('private path');
        $this->assertSame([], Storage::disk('local')->files('curriculum-imports/records'));
    }

    public function test_import_access_is_enforced_on_the_route_and_livewire_requests(): void {
        $this->get('/curricula/import')->assertOk()->assertSee('Import a curriculum');
        Gate::define('import-curricula', fn ($user = null) => false);
        $this->get('/curricula/import')->assertForbidden();
        Livewire::test(CurriculumImport::class)->assertForbidden();
    }

    public function test_oversized_files_are_rejected_and_unknown_row_attributes_cannot_be_saved(): void {
        Livewire::test(CurriculumImport::class)
            ->set('program', self::BSIT)->set('title', 'My curriculum')
            ->set('pdf', $this->pdf()->size(2049))->call('extractChecklist')->assertHasErrors('pdf');
        $store = app(CurriculumImportStore::class);
        $rows = $this->extraction()['subjects'];
        $rows[0]['version'] = 99;
        $this->expectException(ValidationException::class);
        $store->validateRows($rows, [2]);
    }

    public function test_missing_placement_and_elective_groups_are_reported(): void {
        $store = app(CurriculumImportStore::class);
        $rows = $this->extraction()['subjects'];
        $rows[0]['year_level'] = null;
        try {
            $store->validateRows($rows, [2]);
            $this->fail('Checklist year is required.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rows.0.year_level', $exception->errors());
        }
        $rows[0]['entry_type'] = 'Elective option';
        try {
            $store->validateRows($rows, [2]);
            $this->fail('Elective option group is required.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rows.0.elective_group', $exception->errors());
        }
    }

    public function test_expired_preview_cleanup_does_not_remove_saved_sources_or_live_drafts(): void {
        $disk = Storage::disk('local');
        $expired = 'curriculum-imports/drafts/11111111-1111-1111-1111-111111111111.pdf';
        $live = 'curriculum-imports/drafts/22222222-2222-2222-2222-222222222222.pdf';
        $disk->put($expired, 'expired');
        $disk->put($live, 'live');
        $disk->put('curriculum-imports/sources/saved.pdf', 'retained');
        touch($disk->path($expired), now()->subHours(4)->timestamp);
        touch($disk->path($live), now()->subHours(4)->timestamp);
        Cache::put('curriculum-import:22222222-2222-2222-2222-222222222222', ['active' => true], 300);
        $this->artisan('curriculum:prune-import-drafts')->assertSuccessful();
        $disk->assertMissing($expired);
        $disk->assertExists($live);
        $disk->assertExists('curriculum-imports/sources/saved.pdf');
    }

    public function test_real_bsit_pdf_extraction_matches_the_reviewed_reference(): void {
        $path = getenv('BSIT_REFERENCE_PDF') ?: 'C:/Users/NitroV/Downloads/Curriculum Revision for the BSIT program_ver after CHEDRO review 2024.pdf';
        if (! is_file($path)) {
            $this->markTestSkipped('Set BSIT_REFERENCE_PDF to run the real PDF extraction check.');
        }
        $result = app(ProgramOfStudyExtractor::class)->extract($path, null, null);
        $baseline = json_decode(file_get_contents(database_path('imports/bsit-program-of-study.json')), true);
        $this->assertSame([12, 13, 14], $result['pages']);
        $this->assertCount(68, $result['subjects']);
        foreach ($baseline['subjects'] as $index => $expected) {
            foreach (CurriculumImportStore::FIELDS as $field) {
                $this->assertEquals($expected[$field], $result['subjects'][$index][$field], "Row {$index}, {$field}");
            }
        }
        $this->assertCount(2, $result['review_notes']);
    }

    public function test_psychology_pdf_captures_units_when_columns_change_between_pages(): void {
        $path = getenv('PSYCHOLOGY_REFERENCE_PDF');
        if (! $path || ! is_file($path)) {
            $this->markTestSkipped('Set PSYCHOLOGY_REFERENCE_PDF to the supplied Psychology curriculum PDF.');
        }
        $result = app(ProgramOfStudyExtractor::class)->extract($path, null, null);
        $this->assertSame([12, 13, 14, 15], $result['pages']);
        $this->assertCount(41, $result['subjects']);
        foreach ($result['subjects'] as $row) {
            $this->assertNotNull($row['units'], $row['code']);
            $this->assertNotNull($row['year_level'], $row['code']);
            $this->assertNotNull($row['semester'], $row['code']);
        }
        $rows = collect($result['subjects'])->keyBy('code');
        foreach (['PSYCH 2104' => 5, 'PSYCH 2120' => 3, 'PSYCH 3140' => 5,
            'PSYCH 4399A' => 3, 'PSYCH 4135' => 4, 'NSTP 1100' => 3, 'NSTP 1200' => 3] as $code => $units) {
            $this->assertSame($units, $rows[$code]['units'], $code);
        }
        $this->assertSame(3, $rows['PSYCH 3190']['semester']);
        $this->assertSame([21, 19, 18, 16, 17, 20, 3, 6, 7], array_column($result['semester_totals'], 'units'));
        $this->assertTrue(collect($result['source_rows'])->contains(fn ($row) => $row['cells']['units'] === '[3]'));
        $this->assertCount(4, $result['review_notes']);
    }
}
