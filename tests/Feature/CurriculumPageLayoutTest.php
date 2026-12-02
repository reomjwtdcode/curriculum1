<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Catalog\CatalogExplorer;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\PublishesApprovedCurricula;
use Tests\TestCase;

/** The opened curriculum's layout (UI/UX hierarchy check, Nov 18, 2026): order of sections, actions and headings. */
class CurriculumPageLayoutTest extends TestCase
{
    use PublishesApprovedCurricula;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** Asserts that the strings appear in this order in the HTML, from the opened curriculum's header on. */
    private function assertInOrder(string $html, array $needles): void
    {
        $start = strpos($html, 'id="curriculum-detail-title"');
        $this->assertNotFalse($start, 'The curriculum header is missing.');
        $last = $start - 1;
        foreach ($needles as $needle) {
            $position = strpos($html, $needle, $start);
            $this->assertNotFalse($position, 'Missing: '.$needle);
            $this->assertGreaterThan($last, $position, 'Out of order: '.$needle);
            $last = $position;
        }
    }

    public function test_review_comes_right_after_the_header_and_admin_tools_have_their_own_panel(): void
    {
        $id = $this->publishApproved([$this->bsitRow()]);
        $admin = User::factory()->create();
        $admin->assignRole(Roles::SUPER_ADMIN);
        $html = $this->actingAs($admin)->get('/?curriculum='.$id.'&scope=all')->assertOk()->getContent();

        $this->assertInOrder($html, [
            'id="curriculum-detail-title"', 'id="review-workspace-heading"', 'id="admin-tools-heading"',
            'Details for the Program of Study and OAD Checklist', 'Set or reset version number', 'Delete curriculum',
            'id="curriculum-overview-heading"',
        ]);
        // The header card itself no longer holds the Admin forms.
        $header = substr($html, strpos($html, 'id="curriculum-detail-title"'), strpos($html, 'id="review-workspace-heading"') - strpos($html, 'id="curriculum-detail-title"'));
        $this->assertStringNotContainsString('Set or reset version number', $header);
        $this->assertStringNotContainsString('Details for the Program of Study and OAD Checklist', $header);
    }

    public function test_the_chair_sees_actions_by_importance_and_no_admin_tools(): void
    {
        $id = $this->publishApproved([$this->bsitRow()]);
        auth()->user()->givePermissionTo('curricula.revise-approved');
        $html = $this->get('/?curriculum='.$id.'&scope=all')->assertOk()->getContent();

        $this->assertInOrder($html, ['Edit curriculum', 'Compare', 'Change log', 'Download Program of Study (PDF)', 'Download OAD Checklist (PDF)']);
        $this->assertStringNotContainsString('admin-tools-heading', $html);
    }

    /** Header colors (Dec 2, 2026): soft green for Compare and Change log, soft gold for downloads, each with an icon. */
    public function test_view_actions_are_soft_green_and_downloads_are_soft_gold_with_icons(): void
    {
        $id = $this->publishApproved([$this->bsitRow()]);
        $html = $this->get('/?curriculum='.$id.'&scope=all')->assertOk()->getContent();
        $start = strpos($html, 'id="curriculum-detail-title"');
        $header = substr($html, $start, strpos($html, '</section>', $start) - $start);

        $this->assertMatchesRegularExpression('/data-action="compareCurriculum"[^>]*class="button-view"[^>]*>\s*<svg[^>]*>.*?<\/svg>\s*Compare\s*<\/button>/s', $header);
        $this->assertMatchesRegularExpression('/<a class="button-view" href="[^"]+">\s*<svg[^>]*>.*?<\/svg>\s*Change log\s*<\/a>/s', $header);
        foreach (['Download Program of Study (PDF)', 'Download OAD Checklist (PDF)'] as $label) {
            $this->assertMatchesRegularExpression('/<a class="button-download" href="[^"]+" download>\s*<svg[^>]*>.*?<\/svg>\s*'.preg_quote($label, '/').'\s*<\/a>/s', $header);
        }
        $this->assertStringNotContainsString('button-secondary', $header);
    }

    public function test_headings_follow_the_page_outline(): void
    {
        $id = $this->submittableDraft([$this->bsitRow()]);
        $html = $this->get('/?curriculum='.$id.'&scope=all')->assertOk()->getContent();

        // Inside "Review and approval" (h3), OLOI remarks are an h4; the overview names the department list.
        $this->assertMatchesRegularExpression('/<h4[^>]*>OLOI remarks<\/h4>/', $html);
        $this->assertMatchesRegularExpression('/<h4[^>]*>Program departments<\/h4>/', $html);
        $this->assertDoesNotMatchRegularExpression('/<h3[^>]*>(A proposal is in progress|Viewing an earlier version|Corrections must be saved before resubmission)/', $html);
        // The approval list keeps its h3 remarks heading (the record title there is an h2).
        $this->assertStringContainsString('<h3', \Illuminate\Support\Facades\Blade::render('<x-curriculum.remarks :remarks="[]" :show-empty="true" />'));
    }

    public function test_separators_are_middle_dots_not_question_marks(): void
    {
        $rows = [
            ['curriculum_id' => 'c', 'code' => 'IT 1100', 'units' => null, 'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course'],
            ['curriculum_id' => 'c', 'code' => 'IT 4100', 'units' => 3, 'year_level' => 4, 'semester' => 1, 'entry_type' => 'Elective option',
                'specialization' => 'Software Systems', 'elective_group' => 'Professional Electives'],
        ];
        $groups = app(CatalogExplorer::class)->groupChecklist($rows, 'c');

        $this->assertSame(['Major / Specialization: Software Systems · Professional Electives'], $groups['electiveOptions']->keys()->all());
        $this->assertTrue($groups['semesterSummaries']['Year 1 - Semester 1']['has_missing_units']);
        $template = file_get_contents(resource_path('views/curriculum/shared/catalog/curricula.blade.php'));
        $this->assertStringContainsString("' · Some units missing'", $template);
        $this->assertStringNotContainsString("' ? Some units missing'", $template);
    }
}
