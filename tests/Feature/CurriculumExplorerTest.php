<?php

namespace Tests\Feature;

use App\Services\Curriculum\Catalog\CatalogComparison;
use App\Services\Curriculum\Catalog\CatalogExplorer;
use Tests\Fixtures\DemoCatalog;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Support\Facades\Storage;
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
        $this->assertCount(46, $reference['programs']);
        $this->assertCount(46, array_unique(array_column($reference['programs'], 'id')));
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

    public function test_comparison_can_be_opened_from_a_url(): void
    {
        $this->app->bind(\App\Services\Curriculum\Catalog\CatalogRepository::class, \Tests\Fixtures\BsitReferenceCatalog::class);
        $this->get('/?view=compare&left=bsit-checklist-baseline&right=bsit-fictional-revision')
            ->assertOk()
            ->assertSee('Changed fields:')
            ->assertSee('Introducton to Computing')
            ->assertSee('Web Applications Development 1');
    }
}
