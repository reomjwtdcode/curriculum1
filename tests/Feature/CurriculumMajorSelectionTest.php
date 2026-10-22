<?php

namespace Tests\Feature;

use App\Services\Curriculum\Catalog\CatalogRepository;
use App\Services\Curriculum\Import\CurriculumImportStore;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CurriculumMajorSelectionTest extends TestCase
{
    private const BIOLOGY = 'bachelor-of-science-in-biology';
    private const BOTANY = 'bachelor-of-science-in-biology-botany';
    private const ZOOLOGY = 'bachelor-of-science-in-biology-zoology';
    private const BSIT = 'bachelor-of-science-in-information-technology';
    private const MARKETING = 'bachelor-of-science-in-business-administration-marketing-mngt';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Cache::flush();
    }

    private function row(): array
    {
        return [
            'code' => 'BIO 1100', 'title' => 'Biology', 'units' => 3,
            'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => '-',
            'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
            'elective_group' => '', 'source_page' => null,
        ];
    }

    public function test_entry_options_group_programs_and_resolve_all_original_inventory_entries(): void
    {
        $manifest = app(ProgramManifest::class);
        $entries = $manifest->reference()['programs'];
        $this->assertCount(53, $entries);
        $options = $manifest->entryOptions(self::BIOLOGY);
        $this->assertCount(33, $options['programOptions']);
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

    public function test_shared_specialization_options_remain_separate_and_do_not_inflate_units(): void
    {
        $store = app(CurriculumImportStore::class);
        $slot = [...$this->row(), 'entry_type' => 'Elective slot', 'elective_group' => 'Professional Elective One'];
        $choices = [
            [...$this->row(), 'entry_type' => 'Elective option', 'elective_group' => 'Professional Elective One', 'specialization' => 'Track Alpha'],
            [...$this->row(), 'entry_type' => 'Elective option', 'elective_group' => 'Professional Elective One', 'specialization' => 'Track Beta'],
        ];
        $rows = $store->validateRows([$slot, ...$choices]);
        $this->assertSame('Track Alpha', $rows[1]['specialization']);
        $this->assertSame('Track Beta', $store->validateUnfinishedRows($rows)[2]['specialization']);
        $subjects = array_map(fn ($row) => [...$row, 'curriculum_id' => 'shared', 'position' => 1], $rows);
        $grouped = app(\App\Services\Curriculum\Catalog\CatalogExplorer::class)->groupChecklist($subjects, 'shared');
        $this->assertCount(2, $grouped['electiveOptions']);
        $this->assertSame(2, $grouped['electiveOptionCount']);
        $this->assertSame(3, $grouped['semesterSummaries']->sum('units'));
        $this->assertSame('shared', app(ProgramManifest::class)->entryOptions(self::BSIT)['checklistStructure']);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $store->validateRows([[...$slot, 'specialization' => 'Track Alpha']]);
    }

    public function test_older_specialized_records_still_load_without_rewriting_them(): void
    {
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
