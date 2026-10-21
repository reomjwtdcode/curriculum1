<?php

namespace Tests\Feature;

use App\Services\Curriculum\Approval\CurriculumRemarks;
use Tests\TestCase;

class CurriculumRemarksTest extends TestCase
{
    public function test_remarks_survive_resubmission_and_include_only_accessible_parent_versions(): void
    {
        $parent = [
            'id' => 'older', 'version' => 1, 'approval_remarks' => 'Check the units.',
            'approval_history' => [['remarks' => 'Check the units.', 'at' => '2026-10-21T00:00:00Z']],
        ];
        $record = [
            'id' => 'newer', 'version' => 2, 'revision_of' => 'older', 'approval_remarks' => null,
            'approval_history' => [['remarks' => 'Correct <title>.', 'at' => '2026-10-21T01:00:00Z'], ['remarks' => null, 'at' => '2026-10-21T02:00:00Z']],
        ];
        $service = app(CurriculumRemarks::class);
        $remarks = $service->collect($record, ['older' => $parent]);
        $this->assertSame(['Correct <title>.', 'Check the units.'], array_column($remarks, 'text'));
        $this->assertSame([2, 1], array_column($remarks, 'version'));
        $this->assertCount(1, $service->collect($record));
        $html = view('components.curriculum-remarks', ['remarks' => $remarks])->render();
        $this->assertStringContainsString('Correct &lt;title&gt;.', $html);
        $this->assertStringContainsString('text-base', $html);
        $this->assertStringContainsString('Version 1', $html);
    }

    public function test_legacy_current_remarks_are_visible_without_history_and_cycles_stop(): void
    {
        $record = ['id' => 'one', 'version' => 1, 'revision_of' => 'one', 'approval_remarks' => 'Legacy remarks.'];
        $this->assertCount(1, app(CurriculumRemarks::class)->collect($record, ['one' => $record]));
    }
}
