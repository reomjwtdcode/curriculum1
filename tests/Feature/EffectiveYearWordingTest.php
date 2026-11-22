<?php

namespace Tests\Feature;

use App\Services\Curriculum\Catalog\CatalogRepository;
use App\Services\Curriculum\Reference\ProgramManifest;
use Tests\TestCase;

/**
 * A curriculum without a confirmed effective year reads "Not set" everywhere: in the Curricula list and the Subjects
 * tab, as on the opened curriculum ("Effective year not set"). Browser check, Nov 22.
 */
class EffectiveYearWordingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(CatalogRepository::class)->shouldReceive('load')->andReturn($this->catalog());
    }

    public function test_the_curricula_list_says_not_set_for_a_missing_or_blank_effective_year(): void
    {
        $this->get('/?scope=all')->assertOk()
            ->assertSee('<td data-label="Effective year">Not set</td>', false)
            ->assertDontSee('<td data-label="Effective year"></td>', false)
            ->assertSee('<td data-label="Effective year">2024</td>', false)
            ->assertDontSee('Not mapped');
    }

    public function test_the_subjects_tab_says_not_set_for_a_missing_or_blank_effective_year(): void
    {
        $this->get('/?view=catalog&scope=all')->assertOk()
            ->assertSee('<p class="font-medium">Not set</p>', false)
            ->assertDontSee('<p class="font-medium"></p>', false)
            ->assertSee('<p class="font-medium">2024</p>', false)
            ->assertDontSee('Not mapped');
    }

    /** Three approved BSIT curricula: effective year missing, blank, and 2024. */
    private function catalog(): array
    {
        $curricula = $subjects = [];
        foreach (['missing' => null, 'blank' => '', 'dated' => '2024'] as $name => $year) {
            $id = 'year-'.$name;
            $curricula[] = [
                'id' => $id, 'program_id' => 'bachelor-of-science-in-information-technology', 'college_id' => 'engineering',
                'effective_year' => $year, 'version' => 1, 'approval_status' => 'approved', 'label' => 'Year '.$name,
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
            'status' => 'demo', 'message' => 'Fictional curricula for the wording test.'];
    }
}
