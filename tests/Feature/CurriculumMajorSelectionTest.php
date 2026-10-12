<?php

namespace Tests\Feature;

use App\Livewire\CurriculumImport;
use App\Livewire\CurriculumManualEntry;
use App\Services\Curriculum\CatalogRepository;
use App\Services\Curriculum\CurriculumImportStore;
use App\Services\Curriculum\ProgramManifest;
use App\Services\Curriculum\ProgramOfStudyExtractor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class CurriculumMajorSelectionTest extends TestCase {
    private const BIOLOGY = 'bachelor-of-science-in-biology';
    private const BOTANY = 'bachelor-of-science-in-biology-botany';
    private const ZOOLOGY = 'bachelor-of-science-in-biology-zoology';
    private const BSIT = 'bachelor-of-science-in-information-technology';
    private const MARKETING = 'bachelor-of-science-in-business-administration-marketing-mngt';

    protected function setUp(): void {
        parent::setUp();
        Storage::fake('local');
        Cache::flush();
    }

    private function row(): array {
        return [
            'code' => 'BIO 101', 'title' => 'Biology', 'units' => 3,
            'lecture_units' => '3', 'laboratory_units' => '', 'prerequisites' => '-',
            'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
            'elective_group' => '', 'source_page' => null,
        ];
    }

    public function test_entry_options_group_programs_and_resolve_all_original_inventory_entries(): void {
        $manifest = app(ProgramManifest::class);
        $entries = $manifest->reference()['programs'];
        $this->assertCount(43, $entries);
        $options = $manifest->entryOptions(self::BIOLOGY);
        $this->assertCount(31, $options['programOptions']);
        $this->assertSame(['Biotechnology', 'Zoology', 'Botany', 'Microbiology'], array_column($options['majorOptions'], 'name'));
        $this->assertSame([], $manifest->entryOptions(self::BSIT)['majorOptions']);
        foreach ($entries as $entry) {
            $selection = $manifest->resolveSelection($entry['base_program_id'], $entry['major_name'] === null ? '' : $entry['id']);
            $this->assertSame($entry['id'], $selection['id']);
            $this->assertSame($entry['name'], $selection['name']);
        }
        $tracks = $manifest->entryOptions('bachelor-of-science-in-mathematics')['majorOptions'];
        $this->assertSame(['COMPUTER APPLICATION TRACK', 'BIOMATHEMATICS'], array_column($tracks, 'name'));
    }

    public function test_manual_entry_saves_selected_major_and_displays_it_in_the_catalog(): void {
        $component = Livewire::test(CurriculumManualEntry::class)
            ->set('program', self::BIOLOGY)->assertSee('Major / Track (required)')
            ->assertViewHas('majorOptions', fn ($options) => count($options) === 4)
            ->set('major', self::BOTANY)->set('title', 'Botany curriculum')
            ->set('rows', [$this->row()])->set('reviewed', true)
            ->call('saveCurriculum')->assertHasNoErrors();
        $curriculum = collect(app(CatalogRepository::class)->load()['curricula'])->firstWhere('imported', true);
        $component->assertRedirect('/?curriculum='.$curriculum['id']);
        $record = json_decode(Storage::disk('local')->get('curriculum-imports/records/'.$curriculum['id'].'.json'), true);
        $this->assertSame(self::BOTANY, $record['program_id']);
        $this->assertSame(self::BIOLOGY, $record['base_program_id']);
        $this->assertSame('Bachelor of Science in Biology', $record['base_program_name']);
        $this->assertSame(self::BOTANY, $record['major_key']);
        $this->assertSame('Botany', $record['major_name']);
        $this->assertSame(1, $record['version']);
        $this->assertArrayNotHasKey('legacy_major_id', $record);
        $this->get('/?curriculum='.$curriculum['id'])->assertOk()->assertSee('Major / Track: Botany');
        $this->get('/')->assertOk()->assertSee('Major / Track: Botany');
    }

    public function test_missing_wrong_program_and_unknown_majors_are_rejected_without_saving(): void {
        $component = Livewire::test(CurriculumManualEntry::class)
            ->set('program', self::BIOLOGY)->set('title', 'Biology curriculum')->set('rows', [$this->row()])
            ->set('reviewed', true)->call('saveCurriculum')->assertHasErrors('major');
        foreach ([self::MARKETING, 'invented', ['wrong type']] as $major) {
            $component->set('major', $major)->set('reviewed', true)->call('saveCurriculum')->assertHasErrors('major');
        }
        $component->set('program', self::BSIT)->set('major', self::BOTANY)->set('reviewed', true)
            ->call('saveCurriculum')->assertHasErrors('major');
        $this->assertSame([], Storage::disk('local')->files('curriculum-imports/records'));
    }

    public function test_changing_program_resets_major_but_keeps_manual_rows_and_requires_review(): void {
        Livewire::test(CurriculumManualEntry::class)->set('program', self::BIOLOGY)->set('major', self::BOTANY)
            ->set('rows', [$this->row()])->set('reviewed', true)
            ->set('major', self::ZOOLOGY)->assertSet('reviewed', false)->assertSet('rows.0.code', 'BIO 101')
            ->set('reviewed', true)->set('program', self::BSIT)
            ->assertSet('major', '')->assertSet('reviewed', false)->assertSet('rows.0.code', 'BIO 101')
            ->assertViewHas('majorOptions', []);
    }

    public function test_pdf_preview_is_bound_to_its_major_and_saves_the_original_inventory_identity(): void {
        $row = array_replace($this->row(), ['source_page' => 2]);
        $this->mock(ProgramOfStudyExtractor::class)->shouldReceive('extract')->twice()->andReturn([
            'pages' => [2], 'page_count' => 2, 'subjects' => [$row],
            'semester_totals' => [], 'review_notes' => [], 'source_rows' => [],
        ]);
        Livewire::test(CurriculumImport::class)->set('program', self::BIOLOGY)->set('title', 'Biology curriculum')
            ->set('pdf', UploadedFile::fake()->createWithContent('curriculum.pdf', "%PDF-1.4\nexample"))
            ->call('extractChecklist')->assertHasErrors('major')
            ->set('major', self::BOTANY)->call('extractChecklist')->assertHasNoErrors()->assertSee('Botany')
            ->set('major', self::ZOOLOGY)->assertSet('draftToken', null)->assertSet('rows', [])
            ->set('reviewed', true)->call('saveImport')->assertHasErrors('pdf')
            ->call('extractChecklist')->assertHasNoErrors()->set('reviewed', true)->call('saveImport')->assertHasNoErrors();
        $curriculum = collect(app(CatalogRepository::class)->load()['curricula'])->firstWhere('imported', true);
        $this->assertSame(self::ZOOLOGY, $curriculum['program_id']);
        $this->assertSame('Zoology', $curriculum['major_name']);
        Storage::disk('local')->assertExists('curriculum-imports/sources/'.$curriculum['id'].'.pdf');
    }

    public function test_older_specialized_records_still_load_without_rewriting_them(): void {
        $disk = Storage::disk('local');
        $id = app(CurriculumImportStore::class)->saveManual((string) Str::uuid(), 'owner', [
            'program' => self::BOTANY, 'title' => 'Older Botany curriculum',
        ], [$this->row()]);
        $path = 'curriculum-imports/records/'.$id.'.json';
        $record = json_decode($disk->get($path), true);
        foreach (['base_program_id', 'base_program_name', 'major_key', 'major_name'] as $field) {
            unset($record[$field]);
        }
        $original = json_encode($record);
        $disk->put($path, $original);
        $catalog = app(CatalogRepository::class)->load();
        $curriculum = collect($catalog['curricula'])->firstWhere('id', $id);
        $this->assertSame('Botany', $curriculum['major_name']);
        $this->assertSame(self::BIOLOGY, $curriculum['base_program_id']);
        $this->assertSame('Botany', collect($catalog['subjects'])->firstWhere('curriculum_id', $id)['major_name']);
        $this->assertSame($original, $disk->get($path));
    }
}
