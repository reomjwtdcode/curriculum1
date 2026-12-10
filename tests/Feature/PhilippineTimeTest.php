<?php

namespace Tests\Feature;

use App\Services\Curriculum\Approval\Remarks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Tests\Fixtures\PublishesApprovedCurricula;
use Tests\TestCase;

/** Times are saved in UTC but shown in Philippine time, where everyone who uses the module works. */
class PhilippineTimeTest extends TestCase
{
    use PublishesApprovedCurricula;

    private const PHILIPPINE_TIME = 'Dec 11, 2026 2:30 AM';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        // 6:30 PM UTC on Dec 10 is already 2:30 AM on Dec 11 in the Philippines.
        $this->travelTo(Carbon::parse('2026-12-10 18:30:00', 'UTC'));
    }

    public function test_remarks_show_philippine_time(): void
    {
        $remarks = app(Remarks::class)->collect([
            'id' => 'one', 'version' => 1, 'approval_remarks' => null,
            'approval_history' => [['remarks' => 'Check the units.', 'at' => now()->toIso8601String()]],
        ]);
        $html = view('components.curriculum.remarks', ['remarks' => $remarks])->render();

        $this->assertStringContainsString(self::PHILIPPINE_TIME, $html);
        $this->assertStringNotContainsString('UTC', $html);
    }

    public function test_approval_history_shows_philippine_time(): void
    {
        $id = $this->submittableDraft([$this->bsitRow()]);
        $this->changeSavedRecord($id, ['approval_status' => 'submitted', 'approval_history' => [
            ['from' => 'draft', 'to' => 'submitted', 'remarks' => null, 'at' => now()->toIso8601String()],
        ]]);

        $this->get(route('curricula.approval-status'))->assertOk()
            ->assertSee(self::PHILIPPINE_TIME)->assertDontSee('2026 6:30 PM');
    }

    public function test_change_log_page_and_pdf_show_philippine_time(): void
    {
        $id = $this->submittableDraft([$this->bsitRow()]);
        $this->get(route('curricula.change-log', $id))->assertOk()->assertSee(self::PHILIPPINE_TIME);

        $data = null;
        View::composer('curriculum.shared.change-log.pdf', function ($view) use (&$data) {
            $data ??= $view->getData();
        });
        $this->get(route('curricula.change-log.download', $id))->assertOk();
        $html = view('curriculum.shared.change-log.pdf', $data)->render();
        $this->assertStringContainsString('Generated December 11, 2026 2:30 AM.', $html);
        $this->assertStringContainsString(self::PHILIPPINE_TIME, $html);
    }

    public function test_catalog_shows_the_philippine_date_a_curriculum_was_edited(): void
    {
        $this->submittableDraft([$this->bsitRow()]);

        $this->get('/?scope=all')->assertOk()
            ->assertSee('<time datetime="2026-12-11" title="Created Dec 11, 2026">Dec 11, 2026</time>', false);
    }

    public function test_unfinished_drafts_show_philippine_time(): void
    {
        $this->postJson(route('curricula.drafts.store'), [
            'program' => 'bachelor-of-science-in-information-technology', 'major' => null, 'title' => '',
            'rows' => [['code' => '', 'title' => '', 'lecture_units' => 0, 'laboratory_units' => 0, 'units' => 0]],
        ])->assertOk();

        $this->get(route('curricula.drafts'))->assertOk()->assertSee('title="'.self::PHILIPPINE_TIME.'"', false);
    }
}
