<?php

namespace Tests\Feature;

use App\Livewire\CurriculumExplorer;
use App\Services\Curriculum\CatalogComparison;
use App\Services\Curriculum\CatalogExplorer;
use App\Services\Curriculum\CatalogRepository;
use App\Services\Curriculum\DemoCatalog;
use App\Services\Curriculum\ProgramManifest;
use Livewire\Livewire;
use Tests\TestCase;

class CurriculumExplorerTest extends TestCase
{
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
        Livewire::test(CurriculumExplorer::class, ['source' => 'demo'])
            ->assertSee('Sample curricula for review')
            ->call('switchTab', 'catalog')
            ->set('code', 'IT 101')
            ->assertViewHas('subjects', fn ($items) => $items->total() === 4)
            ->call('showHistory', 'code:it 101')
            ->assertSee('Introducton to Computing')
            ->assertSee('Descriptive title')
            ->call('openCurriculum', 'demo-it-2024-v2')
            ->assertSee('Web Application Development')
            ->call('compareCurriculum', 'demo-it-2024-v1')
            ->set('right', 'demo-it-2024-v2')
            ->assertViewHas('comparison', fn ($result) => $result['counts']['changed'] === 3 && $result['counts']['added'] === 1 && $result['counts']['removed'] === 1)
            ->assertSee('Introducton to Computing')
            ->assertSee('Introduction to Computing')
            ->assertSee('Changed fields:');
    }

    public function test_college_and_source_changes_clear_incompatible_selections(): void
    {
        $this->mock(CatalogRepository::class, function ($mock) {
            $mock->shouldReceive('load')->andReturnUsing(fn ($source) => $source === 'demo'
                ? app(DemoCatalog::class)->load()
                : ['colleges' => [], 'departments' => [], 'programs' => [], 'curricula' => [], 'subjects' => [], 'status' => 'empty', 'message' => 'No curriculum records.']);
        });
        Livewire::test(CurriculumExplorer::class, ['source' => 'demo'])
            ->set('program', 'bachelor-of-science-in-information-technology')
            ->set('department', 'engineering:information-technology')
            ->call('selectCollege', 'agriculture')
            ->assertSet('program', '')
            ->assertSet('department', '')
            ->set('left', 'demo-it-2024-v1')
            ->set('source', 'invalid')
            ->assertSet('source', 'database')
            ->assertSet('left', '');
    }

    public function test_catalog_pagination_and_filter_reset_work_together(): void
    {
        Livewire::test(CurriculumExplorer::class, ['source' => 'demo'])
            ->call('switchTab', 'catalog')
            ->assertViewHas('subjects', fn ($items) => $items->total() === 32 && $items->currentPage() === 1 && count($items->items()) === 12)
            ->call('gotoPage', 3)
            ->assertViewHas('subjects', fn ($items) => $items->currentPage() === 3 && count($items->items()) === 8)
            ->set('code', 'IT 101')
            ->assertViewHas('subjects', fn ($items) => $items->currentPage() === 1 && $items->total() === 4);
    }

    public function test_comparison_can_be_opened_from_a_url(): void
    {
        $this->get('/?source=demo&view=compare&left=demo-it-2024-v1&right=demo-it-2024-v2')
            ->assertOk()
            ->assertSee('Changed fields:')
            ->assertSee('Introducton to Computing')
            ->assertSee('Web Application Development');
    }
}
