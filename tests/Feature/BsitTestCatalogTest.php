<?php

namespace Tests\Feature;

use App\Livewire\CurriculumExplorer;
use App\Services\Curriculum\CatalogComparison;
use App\Services\Curriculum\CatalogExplorer;
use App\Services\Curriculum\CatalogRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class BsitTestCatalogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function catalog(): array
    {
        return app(CatalogExplorer::class)->decorate(app(CatalogRepository::class)->load());
    }

    public function test_import_preserves_checklist_totals_elective_slots_options_and_source_anomalies(): void
    {
        DB::shouldReceive('connection')->never();
        $data = $this->catalog();
        $baseline = collect($data['subjects'])->where('curriculum_id', CatalogRepository::BASELINE);
        $checklist = $baseline->where('entry_type', '!=', 'Elective option');
        $this->assertCount(68, $baseline);
        $this->assertCount(50, $checklist);
        $this->assertSame(152, $checklist->sum('units'));
        $this->assertCount(4, $checklist->where('entry_type', 'Elective slot'));
        $this->assertCount(18, $baseline->where('entry_type', 'Elective option'));
        $this->assertCount(68, $baseline->pluck('identity')->unique());

        $curriculum = $data['curricula'][0];
        $this->assertSame(50, $curriculum['subject_count']);
        $this->assertSame(152, $curriculum['total_units']);
        $this->assertCount(8, $curriculum['printed_semester_totals']);
        foreach ($curriculum['printed_semester_totals'] as $term) {
            $this->assertSame($term['units'], $checklist->where('year_level', $term['year_level'])->where('semester', $term['semester'])->sum('units'));
        }
        $this->assertSame('ComSci 1210', $baseline->firstWhere('code', 'COMSCI 2101')['prerequisites']);
        $this->assertSame('', $baseline->firstWhere('code', 'INTECH 2202')['laboratory_units']);
        $this->assertSame('-', $baseline->firstWhere('code', 'INTECH 1100')['laboratory_units']);
        foreach (['ITELEC 4113', 'ITELEC 4117'] as $code) {
            $row = $baseline->firstWhere('code', $code);
            $this->assertSame(['3', '1', 3], [$row['lecture_units'], $row['laboratory_units'], $row['units']]);
        }
        $this->assertSame('Systems Integration and Architecture', $baseline->firstWhere('code', 'COMSCI 2201')['title']);
        $this->assertCount(2, $baseline->where('code', 'ITELEC 4100'));
        $this->assertSame(['unassigned'], $baseline->pluck('department_id')->unique()->values()->all());
    }

    public function test_fictional_revision_produces_intended_differences_without_mutating_baseline(): void
    {
        $data = $this->catalog();
        $baseline = collect($data['subjects'])->where('curriculum_id', CatalogRepository::BASELINE)->values()->all();
        $revision = collect($data['subjects'])->where('curriculum_id', CatalogRepository::REVISION)->values()->all();
        $result = app(CatalogComparison::class)->compare($baseline, $revision);
        $this->assertSame(['added' => 1, 'removed' => 1, 'changed' => 10, 'same' => 57, 'ambiguous' => 0], $result['counts']);
        $rows = collect($result['rows']);
        foreach ([
            'comsci1100' => ['title'], 'comsci1101' => ['lecture_units', 'laboratory_units'],
            'intech1100' => ['units', 'lecture_units'], 'intech1200' => ['title'],
            'intech2100' => ['semester'], 'intech2201' => ['prerequisites'],
            'intech2202' => ['laboratory_units'], 'slot-2' => ['title'],
            'option-software-itelec4115' => ['title'], 'option-network-itelec4211' => ['code'],
        ] as $key => $expectedFields) {
            $row = $rows->firstWhere('key', 'identity:bsit-checklist:'.$key);
            $this->assertSame($expectedFields, array_keys($row['differences']));
        }
        $this->assertSame('Introduction to Computing', collect($baseline)->firstWhere('key', 'comsci1100')['title']);
        $this->assertSame($data, $this->catalog());
        $this->assertSame(153, $data['curricula'][1]['total_units']);
    }

    public function test_imported_checklist_and_fictional_comparison_are_accessible_in_livewire(): void
    {
        Livewire::test(CurriculumExplorer::class)
            ->assertDontSee('View imported BSIT checklist')
            ->assertDontSee('catalog-source', false)
            ->assertDontSee('Demonstration')
            ->assertDontSee('CAIS database')
            ->assertDontSee('Compare with fictional revision')
            ->call('openCurriculum', CatalogRepository::BASELINE)
            ->assertSee('152 checklist units')
            ->assertSee('Lecture units')->assertSee('Laboratory units')
            ->assertSee('Elective options')->assertSee('(IT Elective 4)')
            ->assertSee('Natural Language Processing')->assertSee('ComSci 1210')
            ->assertSee('(blank)')
            ->assertViewHas('curriculumSubjects', fn ($groups) => $groups->count() === 8 && $groups->flatten(1)->count() === 50)
            ->assertViewHas('electiveOptions', fn ($groups) => $groups->count() === 2 && $groups->flatten(1)->count() === 18)
            ->call('compareCurriculum', CatalogRepository::BASELINE)
            ->assertSet('right', CatalogRepository::REVISION)
            ->assertSee('Introducton to Computing')
            ->assertSee('Fictional comparison (Test V2)')
            ->assertViewHas('comparison', fn ($result) => $result['counts']['changed'] === 10 && $result['counts']['ambiguous'] === 0)
            ->call('switchTab', 'catalog')
            ->set('code', 'COMSCI 1100')
            ->assertViewHas('subjects', fn ($rows) => $rows->total() === 2)
            ->call('showHistory', 'identity:bsit-checklist:comsci1100')
            ->assertViewHas('historyData', fn ($history) => count($history['records']) === 2 && isset($history['differences']['title']));
    }

    public function test_one_catalog_supports_urls_latest_filters_and_ignores_obsolete_source_queries(): void
    {
        $this->get('/?view=compare&left='.CatalogRepository::BASELINE.'&right='.CatalogRepository::REVISION)
            ->assertOk()->assertSee('Changed fields:')->assertSee('Fictional Test Course');
        Livewire::test(CurriculumExplorer::class)
            ->assertViewHas('filteredCurricula', fn ($rows) => count($rows) === 1 && $rows[0]['id'] === CatalogRepository::REVISION)
            ->set('scope', 'all')
            ->assertViewHas('filteredCurricula', fn ($rows) => count($rows) === 2)
            ->set('effectiveYear', '2024-2025 (test)')
            ->assertViewHas('filteredCurricula', fn ($rows) => count($rows) === 2)
            ->call('compareCurriculum', CatalogRepository::BASELINE)
            ->assertSet('left', CatalogRepository::BASELINE)->assertSet('right', CatalogRepository::REVISION);
        foreach (['demo', 'database', 'bsit-test'] as $obsoleteSource) {
            $this->get('/?source='.$obsoleteSource)->assertOk()->assertSee('BSIT - Fictional comparison (Test V2)')->assertDontSee('catalog-source', false);
        }
        $this->get('/?source=database&scope=active')->assertOk()->assertSee('BSIT - Fictional comparison (Test V2)');
    }
}
