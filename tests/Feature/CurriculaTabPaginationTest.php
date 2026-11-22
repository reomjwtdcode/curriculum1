<?php

namespace Tests\Feature;

use App\Services\Curriculum\Catalog\CatalogRepository;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

/**
 * Cleanup Step 5g: the Curricula tab shows 20 curricula per page. The heading still counts every match, the page
 * number is kept on a real page of the list, and opening a curriculum keeps the page so going back returns to it.
 */
class CurriculaTabPaginationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(CatalogRepository::class)->shouldReceive('load')->andReturn($this->catalogOf(45));
    }

    public function test_the_first_page_shows_twenty_curricula_and_the_heading_counts_all_of_them(): void
    {
        $this->get('/?scope=all')->assertOk()
            ->assertViewHas('curriculaPage', fn (LengthAwarePaginator $page) => $this->ids($page) === $this->expectedIds(1, 20)
                && $page->total() === 45)
            ->assertSeeText('45 records')
            ->assertSeeText('Showing 1–20 of 45');
    }

    public function test_later_pages_continue_in_the_chosen_sort_order(): void
    {
        $this->get('/?scope=all&page=2')->assertOk()
            ->assertViewHas('curriculaPage', fn ($page) => $this->ids($page) === $this->expectedIds(21, 40))
            ->assertSeeText('Showing 21–40 of 45')
            // The table draws only this page's rows (each row's View and Compare buttons carry its curriculum ID).
            ->assertSee('data-value="page-test-21"', false)
            ->assertSee('data-value="page-test-40"', false)
            ->assertDontSee('data-value="page-test-20"', false)
            ->assertDontSee('data-value="page-test-41"', false);
        $this->get('/?scope=all&page=3')->assertOk()
            ->assertViewHas('curriculaPage', fn ($page) => $this->ids($page) === $this->expectedIds(41, 45))
            ->assertSeeText('45 records');
        // Newest name first: page 1 starts at the end of the list.
        $this->get('/?scope=all&sort=name_desc')->assertOk()
            ->assertViewHas('curriculaPage', fn ($page) => $this->ids($page) === array_reverse($this->expectedIds(26, 45)));
    }

    public function test_a_page_number_past_the_end_shows_the_last_page(): void
    {
        $this->get('/?scope=all&page=99')->assertOk()
            ->assertViewHas('curriculaPage', fn ($page) => $this->ids($page) === $this->expectedIds(41, 45))
            ->assertViewHas('state', fn (array $state) => $state['page'] === 3);
    }

    public function test_a_filter_with_few_matches_shows_one_page_without_pagination(): void
    {
        $this->get('/?scope=all&college=engineering&effectiveYear=2020')->assertOk()
            ->assertViewHas('curriculaPage', fn ($page) => $this->ids($page) === $this->expectedIds(1, 3))
            ->assertSeeText('3 records')
            ->assertDontSee('aria-label="Pagination"', false);
    }

    public function test_opening_a_curriculum_keeps_the_list_page_for_going_back(): void
    {
        $this->get('/?scope=all&page=3&curriculum=page-test-41')->assertOk()
            ->assertViewHas('state', fn (array $state) => $state['page'] === 3 && $state['curriculum'] === 'page-test-41');
    }

    /** @return list<string> */
    private function ids(LengthAwarePaginator $page): array
    {
        return array_column($page->items(), 'id');
    }

    /** @return list<string> */
    private function expectedIds(int $first, int $last): array
    {
        return array_map(fn ($n) => sprintf('page-test-%02d', $n), range($first, $last));
    }

    /**
     * $count approved BSIT curricula, each with one subject (the list only shows curricula with a matching subject).
     * Labels "Curriculum 01".."Curriculum NN" give a fixed A-to-Z order; the first three are effective 2020.
     */
    private function catalogOf(int $count): array
    {
        $curricula = $subjects = [];
        foreach (range(1, $count) as $n) {
            $id = sprintf('page-test-%02d', $n);
            $year = $n <= 3 ? '2020' : '2024';
            $curricula[] = [
                'id' => $id, 'program_id' => 'bachelor-of-science-in-information-technology', 'college_id' => 'engineering',
                'effective_year' => $year, 'version' => 1, 'approval_status' => 'approved',
                'label' => sprintf('Curriculum %02d', $n),
            ];
            $subjects[] = [
                'id' => $id.':IT 101', 'curriculum_id' => $id,
                'program_id' => 'bachelor-of-science-in-information-technology', 'college_id' => 'engineering',
                'department_id' => 'engineering:information-technology', 'effective_year' => $year, 'version' => 1,
                'identity' => null, 'code' => 'IT 101', 'title' => 'Introduction to Computing', 'units' => 3,
                'year_level' => 1, 'semester' => 1, 'prerequisites' => 'None', 'prerequisite_units' => null,
                'class_type' => 'Lecture', 'lab_type' => null,
            ];
        }

        return [...app(ProgramManifest::class)->reference(), 'curricula' => $curricula, 'subjects' => $subjects,
            'status' => 'demo', 'message' => 'Fictional curricula for the pagination test.'];
    }
}
