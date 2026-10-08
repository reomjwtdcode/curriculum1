<?php

namespace Tests\Feature;

use App\Livewire\CurriculumExplorer;
use App\Services\Curriculum\CatalogRepository;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Tests\TestCase;

class CurriculumValidationTest extends TestCase {
    public function test_filters_reject_invalid_ids_types_and_lengths_without_changing_valid_state(): void {
        Livewire::test(CurriculumExplorer::class)
            ->set('code', str_repeat('a', 101))->assertHasErrors(['code' => 'max'])->assertSet('code', '')
            ->set('code', '1100')->assertHasNoErrors('code')
            ->set('keyword', ['unexpected'])->assertHasErrors(['keyword' => 'string'])->assertSet('keyword', '')
            ->set('scope', 'invented')->assertHasErrors('scope')->assertSet('scope', 'latest')
            ->set('paginators.page', ['invalid'])->assertHasErrors('page')->assertSet('paginators.page', 1)
            ->call('selectCollege', 'engineering')
            ->set('program', 'bachelor-of-science-in-agriculture')->assertHasErrors('program')->assertSet('program', '')
            ->set('program', 'bachelor-of-science-in-information-technology')->assertHasNoErrors('program')
            ->call('resetFilters')->assertHasNoErrors();
    }

    public function test_callable_actions_validate_catalog_membership_and_wrong_types(): void {
        Livewire::test(CurriculumExplorer::class)
            ->call('openCurriculum', 'unknown')->assertHasErrors('curriculum')->assertSet('curriculum', '')
            ->call('compareCurriculum', [CatalogRepository::BASELINE])->assertHasErrors('left')->assertSet('left', '')
            ->call('showHistory', 'identity:missing')->assertHasErrors('history')->assertSet('history', '')
            ->call('selectCollege', 'missing')->assertHasErrors('college')->assertSet('college', '')
            ->call('switchTab', 'unknown')->assertHasErrors('tab')->assertSet('tab', 'curricula')
            ->call('openCurriculum', CatalogRepository::BASELINE)->assertHasNoErrors('curriculum')
            ->assertSee('152 checklist units');
    }

    public function test_malformed_url_filters_show_errors_instead_of_crashing_and_numeric_search_stays_literal(): void {
        $this->get('/?program[]=unexpected&view[]=catalog&keyword[]=bad')
            ->assertOk()->assertSee('Check the selected filters or curriculum.');
        $this->get('/?view=catalog&code=1100')
            ->assertOk()->assertSee('Introduction to Computing')->assertDontSee('Check the selected filters');
        $this->get('/?view=catalog&keyword=true')
            ->assertOk()->assertDontSee('Check the selected filters');
        $this->get('/?view=catalog&keyword='.urlencode('<script>alert(1)</script>'))
            ->assertOk()->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_whole_phrase_and_close_spelling_flags_cannot_conflict(): void {
        Livewire::test(CurriculumExplorer::class)
            ->set('wholePhrase', true)->assertSet('similarSpellings', false)
            ->set('similarSpellings', true)->assertSet('similarSpellings', false)
            ->set('wholePhrase', false)->set('similarSpellings', true)->assertSet('similarSpellings', true);
    }

    public function test_unreadable_or_malformed_catalog_files_show_a_retry_state_and_log_once(): void {
        File::partialMock()->shouldReceive('get')
            ->with(database_path('imports/bsit-program-of-study.json'))->once()->andReturn('{invalid json');
        Log::shouldReceive('error')->once()->with(
            'Curriculum catalog files could not be loaded.',
            ['operation' => 'load_catalog', 'exception' => 'JsonException'],
        );
        Livewire::test(CurriculumExplorer::class)
            ->assertSee('The curriculum catalog could not be loaded.')
            ->assertSee('Try again')
            ->assertDontSee('View imported BSIT checklist')
            ->assertViewHas('data', fn ($catalog) => $catalog['status'] === 'unavailable' && $catalog['subjects'] === []);
    }

    public function test_incomplete_catalog_documents_are_not_treated_as_an_empty_success(): void {
        File::shouldReceive('get')->twice()->andReturn('{}', '{}');
        Log::shouldReceive('error')->once();
        $catalog = app(CatalogRepository::class)->load();
        $this->assertSame('unavailable', $catalog['status']);
        $this->assertSame([], $catalog['curricula']);
    }
}
