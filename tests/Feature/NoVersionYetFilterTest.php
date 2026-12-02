<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Curriculum\Approval\ApprovalStatus;
use App\Services\Curriculum\Catalog\CatalogRepository;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

/**
 * Dec 2: the Versions dropdown's "No version yet (on approval)" lists only open proposals (the curricula whose
 * Version column says "On approval"), whatever their status.
 */
class NoVersionYetFilterTest extends TestCase
{
    private const LABEL = 'No version yet (on approval)';

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(CatalogRepository::class)->shouldReceive('load')->andReturn($this->catalog());
    }

    public function test_no_version_yet_lists_only_proposals(): void
    {
        $this->get('/?scope=proposals')->assertOk()
            ->assertViewHas('filteredCurricula', fn (array $curricula) => $this->ids($curricula) === ['proposal-draft', 'proposal-submitted'])
            ->assertSeeText('Curricula without a version yet; each gets one when OLOI approves it.');
    }

    public function test_it_combines_with_the_status_filter(): void
    {
        $this->get('/?scope=proposals&status='.ApprovalStatus::SUBMITTED)->assertOk()
            ->assertViewHas('filteredCurricula', fn (array $curricula) => $this->ids($curricula) === ['proposal-submitted']);
    }

    public function test_the_subjects_tab_shows_only_proposal_subjects(): void
    {
        $this->get('/?view=catalog&scope=proposals')->assertOk()
            ->assertViewHas('subjects', fn (LengthAwarePaginator $page) => $this->ids($page->items(), 'curriculum_id')
                === ['proposal-draft', 'proposal-submitted']);
    }

    public function test_the_choice_is_offered_to_chairs(): void
    {
        $this->get('/')->assertOk()->assertSeeText(self::LABEL);
    }

    /** Dec 2: a proposal reads "On approval" on every catalog tab, as in the Curricula tab's Version column. */
    public function test_subject_lines_of_a_proposal_say_on_approval(): void
    {
        $this->get('/?view=catalog&scope=all')->assertOk()
            ->assertSeeText('On approval')
            ->assertSeeText('Unversioned'); // The legacy record, which is not a proposal.
        $this->get('/?view=catalog&scope=proposals')->assertOk()
            ->assertSeeText('On approval')
            ->assertDontSeeText('Unversioned');
    }

    public function test_subject_history_says_on_approval_for_a_proposal(): void
    {
        $this->get('/?view=catalog&history='.rawurlencode('code:it 101'))->assertOk()
            ->assertSee('2024 · On approval')
            ->assertSee('2024 · Unversioned')
            ->assertSee('2024 · Version 1');
    }

    public function test_compare_says_on_approval_for_a_proposal(): void
    {
        $this->get('/?view=compare&left=proposal-draft&right=approved-v1')->assertOk()
            ->assertSee('proposal-draft · 2024 · On approval')
            ->assertDontSee('proposal-draft · 2024 · Unversioned')
            ->assertSee('legacy-unversioned · 2024 · Unversioned');
    }

    public function test_approved_only_viewers_are_not_offered_the_choice(): void
    {
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('curricula.view-approved');

        $this->actingAs($viewer)->get('/')->assertOk()->assertDontSeeText(self::LABEL);
    }

    /** @return list<string> */
    private function ids(array $items, string $key = 'id'): array
    {
        $ids = array_column($items, $key);
        sort($ids);

        return $ids;
    }

    /**
     * Five BSIT curricula with one subject each: an approved V1, a submitted V1 (an older record, not a proposal),
     * a legacy unversioned draft that is not a proposal (its Version column says "Not mapped"), and two proposals
     * (draft and submitted).
     */
    private function catalog(): array
    {
        $curricula = $subjects = [];
        foreach ([
            'approved-v1' => [ApprovalStatus::APPROVED, 1, false],
            'submitted-v1' => [ApprovalStatus::SUBMITTED, 1, false],
            'legacy-unversioned' => [ApprovalStatus::DRAFT, null, null],
            'proposal-draft' => [ApprovalStatus::DRAFT, null, true],
            'proposal-submitted' => [ApprovalStatus::SUBMITTED, null, true],
        ] as $id => [$status, $version, $proposal]) {
            $curricula[] = [
                'id' => $id, 'series_id' => $id, 'program_id' => 'bachelor-of-science-in-information-technology',
                'college_id' => 'engineering', 'effective_year' => '2024', 'version' => $version,
                'approval_status' => $status, 'label' => $id,
                ...($proposal === null ? [] : ['is_proposal' => $proposal]),
            ];
            $subjects[] = [
                'id' => $id.':IT 101', 'curriculum_id' => $id,
                'program_id' => 'bachelor-of-science-in-information-technology', 'college_id' => 'engineering',
                'department_id' => 'engineering:information-technology', 'effective_year' => '2024', 'version' => $version,
                'identity' => null, 'code' => 'IT 101', 'title' => 'Introduction to Computing', 'units' => 3,
                'year_level' => 1, 'semester' => 1, 'prerequisites' => 'None', 'prerequisite_units' => null,
                'class_type' => 'Lecture', 'lab_type' => null,
            ];
        }

        return [...app(ProgramManifest::class)->reference(), 'curricula' => $curricula, 'subjects' => $subjects,
            'status' => 'demo', 'message' => 'Fictional curricula for the "No version yet" filter test.'];
    }
}
