<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Explorer page structure after the November 17 mockup redesign (the base test case signs in a chair). */
class CatalogExplorerViewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_curricula_tab_renders_one_card_with_sort_in_results_header(): void
    {
        $html = $this->get(route('curricula.index'))->assertOk()->getContent();

        $this->assertStringContainsString('class="catalog-card"', $html);
        $this->assertMatchesRegularExpression('/catalog-results-header.*id="curriculum-sort"/s', $html);
        $this->assertStringContainsString('class="tab-count"', $html);
        $this->assertStringContainsString('college-caption', $html);
    }

    public function test_subject_catalog_tab_keeps_a_standalone_filter_panel(): void
    {
        $html = $this->get(route('curricula.index', ['view' => 'catalog']))->assertOk()->getContent();

        $this->assertStringContainsString('class="panel catalog-filters mb-7"', $html);
        $this->assertStringNotContainsString('class="catalog-card"', $html);
        $this->assertStringContainsString('data-search-form', $html);
    }

    public function test_compare_tab_renders_no_filters(): void
    {
        $html = $this->get(route('curricula.index', ['view' => 'compare']))->assertOk()->getContent();

        $this->assertStringNotContainsString('catalog-filters', $html);
    }
}
