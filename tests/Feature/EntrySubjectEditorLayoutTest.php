<?php

namespace Tests\Feature;

use Tests\TestCase;

/** The pop-up subject editor sizes its fields to its own width (@container), not the screen's. */
class EntrySubjectEditorLayoutTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withCredentials();
    }

    public function test_subject_editor_fields_follow_the_width_of_their_semester_card(): void
    {
        foreach (['/curricula/create', '/curricula/import'] as $page) {
            $html = $this->get($page)->assertOk()->getContent();

            $this->assertMatchesRegularExpression('/<details data-row class="[^"]*@container/', $html, $page);
            $this->assertStringContainsString('@md:grid-cols-2 @3xl:grid-cols-3', $html, $page);
            // The old screen-based field grid (the step-5 totals grid legitimately keeps sm:/lg: columns).
            $this->assertStringNotContainsString('mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3', $html, $page);
        }
    }

    public function test_prefix_and_catalog_number_boxes_line_up_without_a_standing_hint(): void
    {
        foreach (['/curricula/create', '/curricula/import'] as $page) {
            $html = $this->get($page)->assertOk()->getContent();

            // Both boxes sit on the same line, whatever their labels; no hint text pushes one of them down.
            $this->assertStringContainsString('<div class="grid grid-cols-2 items-end gap-3">', $html, $page);
            $this->assertStringNotContainsString('data-code-number-hint', $html, $page);
            $this->assertStringNotContainsString('Use the printed number or placeholder', $html, $page);
            $this->assertStringContainsString('placeholder="e.g. 1100"', $html, $page);
        }
    }
}
