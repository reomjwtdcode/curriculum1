<?php

namespace Tests\Feature;

use App\Services\Curriculum\Catalog\CatalogComparison;
use App\Services\Curriculum\Catalog\CatalogExplorer;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\DemoCatalog;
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

    public function test_query_validation_preserves_parent_filter_order_and_typed_search_values(): void
    {
        $catalog = $this->catalog();
        $validator = app(\App\Services\Curriculum\Validation\CatalogQueryValidator::class);
        $query = $validator->validate([
            'view' => 'catalog', 'college' => 'engineering',
            'program' => 'bachelor-of-science-in-information-technology',
            'code' => '0012', 'wholePhrase' => '1', 'similarSpellings' => 'true',
            'page' => '2',
        ], $catalog, $catalog['curricula']);

        $this->assertSame([], $query->errors);
        $this->assertSame('all', $query->scope);
        $this->assertSame('0012', $query->code);
        $this->assertTrue($query->wholePhrase);
        $this->assertFalse($query->similarSpellings);
        $this->assertSame(2, $query->page);
        $this->assertArrayNotHasKey('errors', $query->state());

        $invalid = $validator->validate([
            'college' => 'agriculture', 'program' => 'bachelor-of-science-in-information-technology',
            'keyword' => ['invalid'], 'page' => -1,
        ], $catalog, $catalog['curricula']);
        $this->assertSame('agriculture', $invalid->college);
        $this->assertSame('', $invalid->program);
        $this->assertSame('', $invalid->keyword);
        $this->assertSame(1, $invalid->page);
        $this->assertArrayHasKey('program', $invalid->errors);
        $this->assertArrayHasKey('keyword', $invalid->errors);
        $this->assertArrayHasKey('page', $invalid->errors);
    }

    public function test_reference_inventory_preserves_all_supplied_entries(): void
    {
        $reference = app(ProgramManifest::class)->reference();
        $this->assertCount(47, app(ProgramManifest::class)->inventoryPrograms());
        $this->assertCount(9, $reference['colleges']);
        $this->assertCount(40, $reference['departments']);
        $this->assertCount(54, $reference['programs']);
        $this->assertCount(54, array_unique(array_column($reference['programs'], 'id')));
        foreach (app(ProgramManifest::class)->data()['colleges'] as $college) {
            foreach ($college['programs'] as $program) {
                $this->assertArrayNotHasKey('department_keys', $program);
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

    public function test_review_overview_and_comparison_choices_distinguish_counted_entries(): void
    {
        $this->app->bind(\App\Services\Curriculum\Catalog\CatalogRepository::class, \Tests\Fixtures\BsitReferenceCatalog::class);
        $this->get('/?curriculum=bsit-checklist-baseline')->assertOk()
            ->assertSee('Curriculum total units')->assertSee('Counted checklist entries')
            ->assertSee('Elective options (not counted)');
        $response = $this->get('/?view=compare&left=bsit-checklist-baseline&right=bsit-checklist-baseline')->assertOk();
        preg_match('/<select\s+id="compare-right"[\s\S]*?<\/select>/', $response->getContent(), $matches);
        $this->assertNotEmpty($matches);
        $this->assertStringNotContainsString('value="bsit-checklist-baseline"', $matches[0]);
        $this->assertStringContainsString('value="bsit-fictional-revision"', $matches[0]);
        $response->assertSee('Choose two different curricula');
    }

    public function test_status_college_year_and_sort_filters_work_together(): void
    {
        $data = app(DemoCatalog::class)->load();
        foreach ($data['curricula'] as $index => &$record) {
            $record['approval_status'] = ['approved', 'approved', 'approved', 'draft', 'returned', 'submitted'][$index];
            $record['created_at'] = '2026-01-0'.($index + 1).'T00:00:00+00:00';
            $record['edited_at'] = '2026-02-0'.(6 - $index).'T00:00:00+00:00';
        }
        unset($record);
        $this->mock(\App\Services\Curriculum\Catalog\CatalogRepository::class)->shouldReceive('load')->andReturn($data);
        foreach (['name_asc' => [0, 1], 'name_desc' => [1, 0], 'created_asc' => [0, 1], 'created_desc' => [1, 0], 'edited_asc' => [1, 0], 'edited_desc' => [0, 1]] as $sort => $order) {
            $expected = array_map(fn ($index) => $data['curricula'][$index]['id'], $order);
            $this->get('/?status=approved&college=engineering&effectiveYear=2020&scope=all&sort='.$sort)
                ->assertOk()->assertViewHas('filteredCurricula', fn ($rows) => array_column($rows, 'id') === $expected);
        }
        foreach (['approved' => 3, 'draft' => 1, 'returned' => 1, 'submitted' => 1] as $status => $count) {
            $this->get('/?scope=all&status='.$status)->assertOk()
                ->assertViewHas('filteredCurricula', fn ($rows) => count($rows) === $count && collect($rows)->every(fn ($row) => $row['approval_status'] === $status));
        }
        $this->get('/?status=approved&scope=latest')->assertOk()->assertViewHas('filteredCurricula', function ($rows) {
            return array_column($rows, 'id') === ['demo-it-2020-v2', 'demo-it-2024-v1'];
        });
        $this->getJson('/?status=unknown')->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->getJson('/?sort=unknown')->assertUnprocessable()->assertJsonValidationErrors('sort');
    }

    public function test_chair_comparison_options_and_urls_are_limited_to_assigned_programs(): void
    {
        $this->app->bind(\App\Services\Curriculum\Catalog\CatalogRepository::class, function () {
            return new class (app(ProgramManifest::class), app(\App\Services\Curriculum\Catalog\SavedCurricula::class), app(\App\Services\Curriculum\Access\AccessScope::class)) extends \App\Services\Curriculum\Catalog\CatalogRepository {
                public function load(): array
                {
                    return app(DemoCatalog::class)->load();
                }
            };
        });
        $chair = auth()->user();
        $chair->curriculumPrograms()->delete();
        \App\Models\Curriculum\ProgramAssignment::create([
            'user_id' => $chair->id, 'program_key' => 'bachelor-of-science-in-information-technology',
        ]);
        $valid = '/?view=compare&left=demo-it-2024-v1&right=demo-it-2024-v2';
        $response = $this->get($valid)->assertOk()->assertSee('Changed fields:');
        preg_match_all('/<select\s+id="compare-(?:left|right)"[\s\S]*?<\/select>/', $response->getContent(), $selects);
        $this->assertCount(2, $selects[0]);
        foreach ($selects[0] as $select) {
            $this->assertStringNotContainsString('demo-agriculture-', $select);
            $this->assertStringContainsString('demo-it-', $select);
        }
        foreach (['left', 'right'] as $side) {
            $this->getJson('/?view=compare&left=demo-it-2024-v1&right=demo-it-2024-v2&'.$side.'=demo-agriculture-2024-v1')
                ->assertUnprocessable()->assertJsonValidationErrors($side);
        }
        // An additional broad viewing permission must not widen a Chair's comparison scope.
        $chair->givePermissionTo('curricula.view-all');
        $this->getJson('/?view=compare&left=demo-it-2024-v1&right=demo-agriculture-2024-v1')
            ->assertUnprocessable()->assertJsonValidationErrors('right');
        $chair->curriculumPrograms()->delete();
        $this->getJson($valid)->assertUnprocessable()->assertJsonValidationErrors(['left', 'right']);
        // An all-departments role compares across programs. The Super Admin, because the demo curricula have no
        // status (Draft), which OLOI no longer sees (Dec 10, 2026).
        $superAdmin = \App\Models\User::factory()->create();
        $superAdmin->assignRole('Super Admin');
        $this->actingAs($superAdmin)->get('/?view=compare&left=demo-it-2024-v1&right=demo-agriculture-2024-v1')
            ->assertOk()->assertSee('id="compare-left-search"', false)->assertSee('id="compare-right-search"', false)
            ->assertViewHas('comparison', fn ($comparison) => $comparison['counts']['added'] > 0 && $comparison['counts']['removed'] > 0);
    }

    public function test_date_sorts_keep_records_with_missing_dates_last(): void
    {
        $rows = [
            ['id' => 'unknown', 'program_name' => 'A', 'created_at' => null, 'edited_at' => null],
            ['id' => 'older', 'program_name' => 'B', 'created_at' => '2026-01-01', 'edited_at' => '2026-03-01'],
            ['id' => 'newer', 'program_name' => 'C', 'created_at' => '2026-02-01', 'edited_at' => '2026-02-01'],
        ];
        $service = app(\App\Services\Curriculum\Catalog\ListService::class);
        foreach (['created_asc' => ['older', 'newer', 'unknown'], 'created_desc' => ['newer', 'older', 'unknown'], 'edited_asc' => ['newer', 'older', 'unknown'], 'edited_desc' => ['older', 'newer', 'unknown']] as $sort => $expected) {
            $this->assertSame($expected, array_column($service->sort($rows, $sort), 'id'));
        }
    }

    public function test_unit_totals_and_counts_match_the_per_curriculum_calculation(): void
    {
        $curricula = [];
        foreach (['a', 'b', 'empty'] as $id) {
            $curricula[] = ['id' => $id, 'program_id' => 'p', 'college_id' => 'c', 'series_id' => $id, 'version' => 1, 'effective_year' => '2024'];
        }
        $subject = fn (string $curriculum, mixed $units, string $type = 'Checklist course') => [
            'curriculum_id' => $curriculum, 'program_id' => 'p', 'department_id' => 'unassigned', 'entry_type' => $type,
            'code' => 'X 1', 'title' => 'T', 'units' => $units,
        ];
        $subjects = [
            $subject('a', '3'), $subject('b', 2), $subject('a', '1.5'), $subject('a', null),
            $subject('b', '4', 'Elective slot'), $subject('a', '9', 'Elective option'), $subject('b', '0'),
        ];
        $data = app(CatalogExplorer::class)->decorate([
            'programs' => [], 'departments' => [], 'colleges' => [], 'curricula' => $curricula, 'subjects' => $subjects,
        ]);

        // The previous implementation: scan every counted subject once per curriculum.
        $counted = array_filter($subjects, fn ($row) => $row['entry_type'] !== 'Elective option');
        foreach ($data['curricula'] as $curriculum) {
            $this->assertSame(collect($counted)->where('curriculum_id', $curriculum['id'])->sum('units'), $curriculum['total_units']);
            $this->assertSame(collect($counted)->where('curriculum_id', $curriculum['id'])->count(), $curriculum['subject_count']);
        }
        $this->assertSame([4.5, 6, 0], array_column($data['curricula'], 'total_units'));
    }
}
