<?php

namespace Tests\Feature;

use App\Services\Curriculum\CatalogRepository;

use App\Livewire\CurriculumExplorer;
use App\Services\Curriculum\CatalogComparison;
use App\Services\Curriculum\CatalogExplorer;
use Tests\Fixtures\DemoCatalog;
use App\Services\Curriculum\ProgramManifest;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CurriculumExplorerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function catalog(): array
    {
        return app(CatalogExplorer::class)->decorate(app(DemoCatalog::class)->load());
    }

    public function test_reference_inventory_preserves_all_supplied_entries(): void
    {
        $reference = app(ProgramManifest::class)->reference();
        $this->assertCount(9, $reference['colleges']);
        $this->assertCount(39, $reference['departments']);
        $this->assertCount(43, $reference['programs']);
        $this->assertCount(43, array_unique(array_column($reference['programs'], 'id')));
        foreach (app(ProgramManifest::class)->data()['colleges'] as $college) {
            foreach ($college['programs'] as $program) {
                $this->assertSame([], $program['department_keys']);
                $this->assertNull($program['legacy_course_id']);
            }
        }
    }

    public function test_latest_is_selected_independently_within_each_effective_year(): void
    {
        $records = app(CatalogExplorer::class)->filterCurricula($this->catalog(), ['scope' => 'latest']);
        $this->assertCount(3, $records);
        $this->assertSame(['2020', '2024'], collect($records)->where('program_id', 'bachelor-of-science-in-information-technology')->pluck('effective_year')->sort()->values()->all());
        $this->assertSame([2], collect($records)->pluck('version')->unique()->values()->all());
    }

    public function test_combined_search_finds_spelling_variants_but_whole_phrase_excludes_them(): void
    {
        $filters = ['college' => 'engineering', 'prefix' => 'IT', 'code' => '101', 'keyword' => 'Introduction', 'scope' => 'all', 'similarSpellings' => true];
        $records = app(CatalogExplorer::class)->filterSubjects($this->catalog()['subjects'], $filters);
        $this->assertCount(4, $records);
        $this->assertCount(2, array_filter($records, fn ($s) => $s['similar_match']));
        $this->assertCount(2, app(CatalogExplorer::class)->filterSubjects($this->catalog()['subjects'], [...$filters, 'wholePhrase' => true]));
        $this->assertCount(0, app(CatalogExplorer::class)->filterSubjects($this->catalog()['subjects'], [...$filters, 'college' => 'agriculture']));
    }

    public function test_subject_history_spans_programs_and_effective_years(): void
    {
        $history = app(CatalogComparison::class)->history($this->catalog()['subjects'], 'code:ge 101');
        $this->assertCount(6, $history['records']);
        $this->assertCount(2, array_unique(array_column($history['records'], 'program_id')));
        $this->assertCount(2, array_unique(array_column($history['records'], 'effective_year')));
    }

    public function test_livewire_filters_details_history_and_comparison_render(): void
    {
        Livewire::test(CurriculumExplorer::class)
            ->assertSee('The imported BSIT checklist is available below')
            ->call('switchTab', 'catalog')
            ->set('code', 'COMSCI 1100')
            ->assertViewHas('subjects', fn ($items) => $items->total() === 2)
            ->call('showHistory', 'identity:bsit-checklist:comsci1100')
            ->assertSee('Introducton to Computing')
            ->assertSee('Descriptive title')
            ->call('openCurriculum', CatalogRepository::BASELINE)
            ->assertSee('Web Applications Development 1')
            ->call('compareCurriculum', CatalogRepository::BASELINE)
            ->set('right', CatalogRepository::REVISION)
            ->assertViewHas('comparison', fn ($result) => $result['counts']['changed'] === 10 && $result['counts']['added'] === 1 && $result['counts']['removed'] === 1)
            ->assertSee('Introducton to Computing')
            ->assertSee('Introduction to Computing')
            ->assertSee('Changed fields:');
    }

    public function test_college_changes_clear_incompatible_selections(): void
    {
        Livewire::test(CurriculumExplorer::class)
            ->set('program', 'bachelor-of-science-in-information-technology')
            ->set('department', 'engineering:information-technology')
            ->call('selectCollege', 'agriculture')
            ->assertSet('program', '')
            ->assertSet('department', '')
            ->assertViewHas('filteredCurricula', fn ($rows) => count($rows) === 0)
            ->call('resetFilters')
            ->assertViewHas('filteredCurricula', fn ($rows) => count($rows) === 1);
    }

    public function test_catalog_pagination_and_filter_reset_work_together(): void
    {
        Livewire::test(CurriculumExplorer::class)
            ->call('switchTab', 'catalog')
            ->assertViewHas('subjects', fn ($items) => $items->total() === 136 && $items->currentPage() === 1 && count($items->items()) === 12)
            ->call('gotoPage', 12)
            ->assertViewHas('subjects', fn ($items) => $items->currentPage() === 12 && count($items->items()) === 4)
            ->set('code', 'COMSCI 1100')
            ->assertViewHas('subjects', fn ($items) => $items->currentPage() === 1 && $items->total() === 2);
    }

    public function test_comparison_can_be_opened_from_a_url(): void
    {
        $this->get('/?view=compare&left=bsit-checklist-baseline&right=bsit-fictional-revision')
            ->assertOk()
            ->assertSee('Changed fields:')
            ->assertSee('Introducton to Computing')
            ->assertSee('Web Applications Development 1');
    }
}
