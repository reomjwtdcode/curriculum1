<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class CurriculumStatusBadgeTest extends TestCase
{
    public function test_each_status_shows_its_label_and_colour_class(): void
    {
        foreach ([
            'draft' => ['Draft', 'status-badge-draft'],
            'submitted' => ['For Approval', 'status-badge-submitted'],
            'approved' => ['Approved', 'status-badge-approved'],
            'returned' => ['For Revision', 'status-badge-returned'],
        ] as $status => [$label, $class]) {
            $html = Blade::render('<x-curriculum.status :status="$status" />', ['status' => $status]);
            $this->assertStringContainsString($label, $html);
            $this->assertStringContainsString($class, $html);
        }
    }

    public function test_an_unexpected_status_is_shown_as_is_not_as_draft(): void
    {
        $html = Blade::render('<x-curriculum.status :status="$status" />', ['status' => 'archived']);
        $this->assertStringContainsString('archived', $html);
        $this->assertStringNotContainsString('Draft', $html);
    }

    public function test_catalog_summary_card_uses_the_shared_label(): void
    {
        $this->get('/')->assertOk()->assertSee('For Approval')->assertDontSee('For approval');
    }
}
