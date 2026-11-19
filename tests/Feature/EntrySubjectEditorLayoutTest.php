<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Semesters sit two to a row on wide screens, so the inline subject editor sizes its fields to its card, not the screen. */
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
}
