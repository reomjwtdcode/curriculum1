<?php

namespace Tests\Feature;

use Tests\TestCase;

/** The add/edit pages show one step at a time: the markup the stepper (public/js/entry/stepper.js) relies on. */
class EntryStepperTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withCredentials();
    }

    public function test_manual_entry_renders_five_steps_with_subjects_before_the_map(): void
    {
        $html = $this->get('/curricula/create')->assertOk()
            ->assertSee('data-entry-stepper', false)
            ->assertSeeInOrder(['data-step-target="1"', 'data-step-target="2"', 'data-step-target="3"', 'data-step-target="4"', 'data-step-target="5"'], false)
            ->assertSeeInOrder(['data-step="1"', 'data-step="2"', '3. Subjects by year and semester', '4. Curriculum map', '5. Review and submit'], false)
            ->getContent();

        $this->assertSame(1, substr_count($html, 'data-save-working-draft'));
        $this->assertStringContainsString('data-step-footer', $html);
        // Next can be locked; the footer has a place to say why.
        $this->assertStringContainsString('data-step-lock-reason', $html);
    }

    public function test_import_renders_the_same_five_steps_with_the_upload_as_step_one(): void
    {
        $html = $this->get('/curricula/import')->assertOk()
            ->assertSeeInOrder(['data-entry-stepper', 'data-extract-form', '3. Review the extracted checklist', '4. Curriculum map', '5. Review and submit'], false)
            ->getContent();

        $this->assertMatchesRegularExpression('/<form[^>]*data-extract-form[^>]*data-step="1"|<form[^>]*data-step="1"[^>]*data-extract-form/s', $html);
        $this->assertSame(1, substr_count($html, 'data-save-working-draft'));
        $this->assertStringContainsString('data-step-footer', $html);
    }

    public function test_import_step_one_has_a_change_action_for_after_extraction(): void
    {
        $html = $this->get('/curricula/import')->assertOk()->getContent();

        // The step-1 fields are grouped so they can be locked once the PDF has been read.
        $this->assertStringContainsString('data-source-fields', $html);
        // Hidden until extraction; it asks before clearing the extracted subjects.
        $this->assertMatchesRegularExpression('/<button[^>]*data-change-source[^>]*hidden|<button[^>]*hidden[^>]*data-change-source/s', $html);
        $this->assertStringContainsString('Change program or document', $html);
    }
}
