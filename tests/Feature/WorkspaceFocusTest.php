<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Editor pages collapse the sidebar on wide screens too (focus mode); other pages keep it fixed. */
class WorkspaceFocusTest extends TestCase
{
    public function test_editor_pages_use_focus_mode(): void
    {
        $draft = $this->postJson('/curricula/drafts', ['program' => 'bachelor-of-science-in-agriculture', 'major' => null, 'title' => '',
            'rows' => [['code' => '', 'title' => '', 'lecture_units' => 0, 'laboratory_units' => 0, 'units' => 0]]])->assertOk()->json('data.id');
        foreach (['/curricula/create', '/curricula/import', '/curricula/drafts/'.$draft.'/edit'] as $url) {
            $this->get($url)->assertOk()->assertSee('data-workspace-focus', false);
        }
    }

    public function test_other_pages_keep_the_fixed_sidebar(): void
    {
        $focused = [];
        foreach (['/curricula/drafts', '/curricula/approval-status', '/curricula/programs'] as $url) {
            if (str_contains($this->get($url)->assertOk()->getContent(), 'data-workspace-focus')) {
                $focused[] = $url;
            }
        }
        $this->assertSame([], $focused);
    }
}
