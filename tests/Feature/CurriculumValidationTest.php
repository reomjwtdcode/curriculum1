<?php

namespace Tests\Feature;

use App\Services\Curriculum\Catalog\CatalogRepository;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class CurriculumValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->bind(CatalogRepository::class, \Tests\Fixtures\BsitReferenceCatalog::class);
    }

    public function test_checklist_review_links_target_the_correct_course_occurrence(): void
    {
        $data = app(CatalogRepository::class)->load();
        $curriculum = $data['curricula'][0];
        $row = collect($data['subjects'])->first(fn ($subject) => $subject['curriculum_id'] === $curriculum['id']
            && $subject['code'] === 'COMSCI 2101');
        $anchor = 'course-'.hash('sha256', (string) $row['id']);
        $this->get('/?curriculum='.urlencode($curriculum['id']))->assertOk()
            ->assertSee('Current checklist review checks')
            ->assertSee('COMSCI1210 was not found in this checklist')
            ->assertSee('href="#'.$anchor.'"', false)
            ->assertSee('id="'.$anchor.'"', false);
    }

    public function test_malformed_url_filters_show_errors_instead_of_crashing_and_numeric_search_stays_literal(): void
    {
        $this->get('/?program[]=unexpected&view[]=catalog&keyword[]=bad')
            ->assertOk()->assertSee('Check the selected filters or curriculum.');
        $this->get('/?view=catalog&code=1100')
            ->assertOk()->assertSee('Introduction to Computing')->assertDontSee('Check the selected filters');
        $this->get('/?view=catalog&keyword=true')
            ->assertOk()->assertDontSee('Check the selected filters');
        $this->get('/?view=catalog&keyword='.urlencode('<script>alert(1)</script>'))
            ->assertOk()->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_incomplete_catalog_documents_are_not_treated_as_an_empty_success(): void
    {
        File::shouldReceive('get')->twice()->andReturn('{}', '{}');
        Log::shouldReceive('error')->once();
        $catalog = app(CatalogRepository::class)->load();
        $this->assertSame('unavailable', $catalog['status']);
        $this->assertSame([], $catalog['curricula']);
    }
}
