<?php

namespace Tests\Feature;

use App\Services\Curriculum\Catalog\CatalogRepository;
use App\Services\Curriculum\Import\ImportStore;
use App\Services\Curriculum\Import\ProgramOfStudyExtractor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class NativeCurriculumTest extends TestCase
{
    private const BSIT = 'bachelor-of-science-in-information-technology';
    private const BIOLOGY = 'bachelor-of-science-in-biology';
    private const BOTANY = 'bachelor-of-science-in-biology-botany';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->bind(CatalogRepository::class, \Tests\Fixtures\BsitReferenceCatalog::class);
        Storage::fake('local');
        Cache::flush();
        $this->withCredentials();
    }

    private function row(array $overrides = []): array
    {
        return array_replace([
            'code' => 'IT 1100', 'title' => ' Original  Title ', 'units' => '2',
            'lecture_units' => '2', 'laboratory_units' => '0', 'prerequisites' => '-',
            'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
            'elective_group' => '', 'source_page' => null,
        ], $overrides);
    }

    private function form(array $overrides = []): array
    {
        $response = $this->get('/curricula/create')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());

        return array_replace([
            'draftToken' => $response->viewData('draftToken'), 'program' => self::BSIT,
            'major' => '', 'title' => 'Manual curriculum', 'effectiveYear' => '',
            'sourceReference' => '', 'rows' => [$this->row()], 'reviewed' => true,
        ], $overrides);
    }

    public function test_manual_builder_starts_locked_and_invalid_program_selections_cannot_be_saved(): void
    {
        $this->get('/curricula/create')->assertOk()
            ->assertSee('data-entry-controls disabled', false)
            ->assertSee('Select a college and program before building the checklist.');
        foreach ([['program' => '', 'major' => '', 'error' => 'program'],
            ['program' => self::BIOLOGY, 'major' => '__choose__', 'error' => 'major'],
            ['program' => self::BSIT, 'major' => self::BOTANY, 'error' => 'major']] as $selection) {
            $this->postJson('/curricula/manual', $this->form([
                'program' => $selection['program'], 'major' => $selection['major'],
            ]))->assertUnprocessable()->assertJsonValidationErrors($selection['error']);
        }
        $this->assertSame([], Storage::disk('local')->files('curriculum-imports/records'));
    }

    private function extract(array $overrides = [])
    {
        if (! session()->isStarted()) {
            $this->get('/curricula/import')->assertOk();
        }
        $this->withCookie(config('session.cookie'), session()->getId());
        $filename = ($overrides['major'] ?? '') === self::BOTANY
            ? 'Bachelor_of_Science_in_Biology_major_in_Botany.pdf'
            : 'Bachelor_of_Science_in_Information_Technology.pdf';
        return $this->post('/curricula/extract', array_replace([
            'program' => self::BSIT, 'title' => 'Uploaded curriculum',
            'pdf' => UploadedFile::fake()->createWithContent($filename, "%PDF-1.4\nexample"),
        ], $overrides), ['Accept' => 'application/json']);
    }

    private function mockExtraction(): void
    {
        $this->mock(ProgramOfStudyExtractor::class)->shouldReceive('extract')->once()->andReturn([
            'pages' => [2], 'page_count' => 3, 'semester_totals' => [], 'review_notes' => [], 'source_rows' => [],
            'subjects' => [$this->row(['source_page' => 2])],
        ]);
    }

    public function test_pages_render_native_controls_without_livewire_or_alpine(): void
    {
        foreach (['/', '/curricula/create', '/curricula/import'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('wire:', false)->assertDontSee('x-data', false)
                ->assertDontSee('/livewire/', false)->assertSee('csrf-token', false)
                ->assertSee('name="curriculum-js-base"', false)
                ->assertSee('src="'.asset('js/app.js').'?v='.hash_file('sha256', public_path('js/app.js')).'"', false);
        }
        $this->get('/curricula/create')->assertSee('data-row-template', false)->assertSee('Total units (required)');
        $this->get('/curricula/create')->assertSee('readonly aria-label="Total units, calculated', false);
        $this->get('/curricula/import')->assertDontSee('readonly aria-label="Total units, calculated', false);
        foreach (['/curricula/create', '/curricula/import'] as $url) {
            $this->get($url)->assertSee('data-prerequisite-search', false)
                ->assertSee('data-prerequisite-choice', false)->assertSee('data-row-field="prerequisite_text"', false);
        }
    }

    public function test_explorer_filters_paginates_opens_history_and_compares_through_http(): void
    {
        $this->get('/?view=catalog')->assertOk()->assertViewHas('subjects', fn ($items) => $items->total() === 136 && count($items) === 12);
        $this->get('/?view=catalog&page=12')->assertOk()->assertViewHas('subjects', fn ($items) => $items->currentPage() === 12 && count($items) === 4);
        $this->get('/?view=catalog&code=COMSCI%201100&history=identity:bsit-checklist:comsci1100')
            ->assertOk()->assertViewHas('subjects', fn ($items) => $items->total() === 2)
            ->assertViewHas('historyData', fn ($result) => count($result['records']) === 2 && isset($result['differences']['title']));
        $this->get('/?curriculum='.\Tests\Fixtures\BsitReferenceCatalog::BASELINE)->assertOk()->assertSee('152 checklist units')
            ->assertSee('Natural Language Processing')->assertSee('(blank)')
            ->assertViewHas('electiveOptions', fn ($groups) => $groups->flatten(1)->count() === 18);
        $this->get('/?view=compare&left='.\Tests\Fixtures\BsitReferenceCatalog::BASELINE.'&right='.\Tests\Fixtures\BsitReferenceCatalog::REVISION)
            ->assertOk()->assertSee('Fictional comparison (Test V2)')->assertSee('Changed fields:')
            ->assertViewHas('comparison', fn ($result) => $result['counts']['changed'] === 10 && $result['counts']['added'] === 1 && $result['counts']['removed'] === 1);
        $this->get('/?scope=all')->assertOk()->assertViewHas('filteredCurricula', fn ($items) => count($items) === 2);
        $this->get('/?college=agriculture')->assertOk()->assertViewHas('filteredCurricula', []);
    }

    public function test_ajax_catalog_contract_and_canonical_scope_flags_and_page(): void
    {
        $response = $this->getJson('/?view=catalog&wholePhrase=true&similarSpellings=true&page=999');
        $response->assertOk()->assertJsonPath('success', true)->assertJsonPath('errors', null)
            ->assertJsonPath('data.state.similarSpellings', false)->assertJsonPath('data.state.scope', 'all')
            ->assertJsonPath('data.state.page', 12);
        $this->assertStringContainsString('data-explorer', $response->json('data.html'));
        $this->getJson('/?scope=active')->assertOk()->assertJsonPath('data.state.scope', 'latest');
        foreach (['demo', 'database', 'bsit-test'] as $source) {
            $this->get('/?source='.$source)->assertOk()->assertDontSee('catalog-source', false);
        }
    }

    public function test_ajax_rejects_invalid_filter_types_membership_lengths_and_dependent_choices(): void
    {
        $cases = [
            ['keyword' => ['bad']], ['code' => str_repeat('x', 101)], ['scope' => 'invented'],
            ['page' => ['bad']], ['curriculum' => 'missing'], ['history' => 'missing'], ['left' => ['bad']],
            ['view' => 'missing'], ['college' => 'missing'], ['wholePhrase' => 'maybe'],
            ['college' => 'engineering', 'program' => 'bachelor-of-science-in-agriculture'],
        ];
        foreach ($cases as $case) {
            $this->getJson('/?'.http_build_query($case))->assertUnprocessable()->assertJsonPath('success', false)
                ->assertJsonStructure(['success', 'message', 'data', 'errors']);
        }
    }

    public function test_unavailable_catalog_is_explicit_and_retryable(): void
    {
        File::partialMock()->shouldReceive('get')->with(database_path('imports/bsit-program-of-study.json'))->once()->andReturn('{bad json');
        Log::shouldReceive('error')->once()->with('Curriculum catalog files could not be loaded.', ['operation' => 'load_catalog', 'exception' => 'JsonException']);
        $this->get('/')->assertOk()->assertSee('The curriculum catalog could not be loaded.')->assertSee('Try again')
            ->assertViewHas('data', fn ($catalog) => $catalog['status'] === 'unavailable' && $catalog['subjects'] === []);
    }

    public function test_manual_http_save_preserves_source_cells_units_electives_and_idempotency(): void
    {
        $form = $this->form(['rows' => [
            $this->row(['lecture_units' => '2']), $this->row(['code' => 'ELEC 1000', 'entry_type' => 'Elective slot', 'lecture_units' => '3', 'units' => '3', 'semester' => 3]),
            $this->row(['code' => 'IT 2110', 'entry_type' => 'Elective option', 'lecture_units' => '3', 'units' => '3', 'elective_group' => 'Options', 'year_level' => null, 'semester' => null]),
        ]]);
        $response = $this->postJson('/curricula/manual', $form)->assertOk()->assertJsonPath('success', true);
        $id = $response->json('data.id');
        $saved = $this->savedRecord($id);
        $this->assertSame(' Original  Title ', $saved['subjects'][0]['title']);
        $this->assertSame('0', $saved['subjects'][0]['laboratory_units']);
        $this->assertSame('-', $saved['subjects'][0]['prerequisites']);
        $this->assertNull($saved['source']['pdf_path']);
        $this->assertNull($saved['subjects'][0]['source_page']);
        // A new save is a draft proposal; it gets a version number when OLOI approves it.
        $this->assertNull($saved['version']);
        $this->assertSame('draft', $saved['approval_status']);
        $this->assertNull($saved['effective_year']);
        $this->get('/?curriculum='.$id)->assertOk()->assertSee('5 checklist units')->assertSee('Manual entry');
        $this->postJson('/curricula/manual', array_replace($form, ['title' => 'Changed retry']))->assertOk()->assertJsonPath('data.id', $id);
        $this->assertSame(1, \App\Models\Cais\CurriculumProposal::where('record_id', $id)->count());
        $this->assertSame('Manual curriculum', $this->savedRecord($id)['label']);
        $this->assertSame([], Storage::disk('local')->files('curriculum-imports/records'));
    }

    public function test_manual_multiple_prerequisites_and_specific_text_are_saved_and_displayed(): void
    {
        $first = (string) Str::uuid();
        $second = (string) Str::uuid();
        $current = (string) Str::uuid();
        $row = fn ($key, $overrides = []) => $this->row([
            'row_key' => $key, 'prerequisite_subjects' => [], 'prerequisite_text' => '', ...$overrides,
        ]);
        $form = $this->form(['rows' => [
            $row($first, ['code' => 'IT 1100', 'year_level' => 1, 'semester' => 3]),
            $row($second, ['code' => 'IT 1101', 'year_level' => 2, 'semester' => 1]),
            $row($current, ['code' => 'IT 2100', 'year_level' => 2, 'semester' => 2,
                'prerequisite_subjects' => [$first, $second], 'prerequisite_text' => '  Third-year standing  ',
                'prerequisites' => 'untrusted display text']),
        ]]);
        $id = $this->postJson('/curricula/manual', $form)->assertOk()->json('data.id');
        $saved = $this->savedRecord($id);
        $this->assertSame([$first, $second], $saved['subjects'][2]['prerequisite_subjects']);
        $this->assertSame('  Third-year standing  ', $saved['subjects'][2]['prerequisite_text']);
        $this->assertSame('IT 1100, IT 1101;   Third-year standing  ', $saved['subjects'][2]['prerequisites']);
        $this->get('/?curriculum='.$id)->assertOk()->assertSee('IT 1100, IT 1101;   Third-year standing  ');
    }

    public function test_manual_http_save_recalculates_units_instead_of_trusting_the_submitted_total(): void
    {
        $form = $this->form(['rows' => [
            $this->row(['lecture_units' => '3', 'laboratory_units' => '1', 'units' => '12']),
            $this->row(['lecture_units' => '0', 'laboratory_units' => '0', 'units' => '12']),
            $this->row(['lecture_units' => '1', 'laboratory_units' => '2', 'units' => '12']),
        ]]);
        $id = $this->postJson('/curricula/manual', $form)->assertOk()->json('data.id');
        $saved = $this->savedRecord($id);
        $this->assertSame(['4', '0', '3'], array_column($saved['subjects'], 'units'));
        $this->assertSame('0', $saved['subjects'][1]['laboratory_units']);
        $this->get('/?curriculum='.$id)->assertOk()->assertSee('7 checklist units');
    }

    public function test_manual_review_metadata_and_row_errors_use_field_keys_without_saving(): void
    {
        $form = $this->form();
        $this->postJson('/curricula/manual', array_replace($form, ['reviewed' => false]))->assertUnprocessable()->assertJsonValidationErrors('reviewed');
        $this->postJson('/curricula/manual', array_replace($form, [
            'program' => 'invented', 'title' => '', 'effectiveYear' => ['bad'], 'sourceReference' => str_repeat('x', 256),
        ]))->assertUnprocessable()->assertJsonValidationErrors(['program', 'title', 'effectiveYear', 'sourceReference']);
        $this->postJson('/curricula/manual', array_replace($form, ['rows' => [$this->row(['units' => '', 'year_level' => null])]]))
            ->assertUnprocessable()->assertJsonValidationErrors('rows.0.units');
        $this->postJson('/curricula/manual', array_replace($form, ['rows' => [$this->row(['version' => 9])]]))
            ->assertUnprocessable()->assertJsonValidationErrors('rows.0');
        $this->postJson('/curricula/manual', array_replace($form, ['rows' => []]))->assertUnprocessable()->assertJsonValidationErrors('rows');
        $this->assertSame([], Storage::disk('local')->files('curriculum-imports/records'));
    }

    public function test_manual_form_token_cannot_be_forged_or_used_by_another_session(): void
    {
        $form = $this->form();
        $this->postJson('/curricula/manual', array_replace($form, ['draftToken' => 'forged']))->assertUnprocessable()->assertJsonValidationErrors('draftToken');
        $this->app['session']->migrate(true);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->postJson('/curricula/manual', $form)->assertUnprocessable()->assertJsonValidationErrors('draftToken');
    }

    public function test_major_choices_and_pair_validation_are_shared_by_manual_and_pdf_workflows(): void
    {
        $this->getJson('/curricula/majors?program='.self::BIOLOGY)->assertOk()->assertJsonCount(4, 'data.majorOptions');
        $this->getJson('/curricula/majors?program='.self::BSIT)->assertOk()->assertJsonCount(0, 'data.majorOptions');
        $this->getJson('/curricula/majors?program[]=bad')->assertUnprocessable()->assertJsonValidationErrors('program');
        $form = $this->form(['program' => self::BIOLOGY]);
        foreach (['invented', ['bad'], 'bachelor-of-science-in-business-administration-marketing-mngt'] as $major) {
            $this->postJson('/curricula/manual', array_replace($form, ['major' => $major]))->assertUnprocessable()->assertJsonValidationErrors('major');
        }
        $response = $this->postJson('/curricula/manual', array_replace($form, ['major' => self::BOTANY]))->assertOk();
        $record = $this->savedRecord($response->json('data.id'));
        $this->assertSame(self::BOTANY, $record['program_id']);
        $this->assertSame(self::BIOLOGY, $record['base_program_id']);
        $this->assertSame('Botany', $record['major_name']);
        $response = $this->postJson('/curricula/manual', $this->form(['program' => self::BIOLOGY, 'major' => '']))->assertOk();
        $record = $this->savedRecord($response->json('data.id'));
        $this->assertSame(self::BIOLOGY, $record['program_id']);
        $this->assertNull($record['major_name']);
        $this->extract(['program' => self::BIOLOGY])->assertUnprocessable()->assertJsonValidationErrors('pdf');
    }

    public function test_pdf_preview_edit_review_save_and_duplicate_rejection_use_http(): void
    {
        $this->mockExtraction();
        $preview = $this->extract(['program' => self::BIOLOGY, 'major' => self::BOTANY])->assertOk()->json('data');
        $body = ['draftToken' => $preview['token'], 'rows' => [$this->row(['title' => ' Corrected  Title ', 'source_page' => 2])], 'reviewed' => false];
        $this->postJson('/curricula/imports', $body)->assertUnprocessable()->assertJsonValidationErrors('reviewed');
        $body['reviewed'] = true;
        $invalidIdentity = $body;
        $invalidIdentity['rows'][0]['code'] = 'MATH';
        $this->postJson('/curricula/imports', $invalidIdentity)->assertUnprocessable()->assertJsonValidationErrors('rows.0.code');
        $response = $this->postJson('/curricula/imports', $body)->assertOk();
        $id = $response->json('data.id');
        $this->postJson('/curricula/imports', $body)->assertOk()->assertJsonPath('data.id', $id);
        $record = $this->savedRecord($id);
        $this->assertSame(' Corrected  Title ', $record['subjects'][0]['title']);
        $this->assertSame('0', $record['subjects'][0]['laboratory_units']);
        $this->assertSame('2', $record['subjects'][0]['units']);
        $this->assertSame(self::BOTANY, $record['program_id']);
        Storage::disk('local')->assertExists('curriculum-imports/sources/'.$id.'.pdf');
        $this->extract(['program' => self::BIOLOGY, 'major' => self::BOTANY])->assertUnprocessable()->assertJsonValidationErrors('pdf');
    }

    public function test_a_misread_prefix_can_be_corrected_until_the_curriculum_is_approved(): void
    {
        $this->mockExtraction();
        $preview = $this->extract()->assertOk()->json('data');
        // The PDF review: the extracted IT 1100 is saved as ITT 1100.
        $body = ['draftToken' => $preview['token'], 'reviewed' => true, 'rows' => [$this->row(['source_page' => 2, 'code' => 'ITT 1100'])]];
        $id = $this->postJson('/curricula/imports', $body)->assertOk()->json('data.id');
        $this->assertSame('ITT 1100', $this->savedRecord($id)['subjects'][0]['code']);
        // The saved draft has never been approved, so no prefix is locked in its editor either.
        $page = $this->get('/curricula/'.$id.'/edit')->assertOk();
        $this->assertSame([], $page->viewData('lockedPrefixes'));
        $record = $page->viewData('revision');
        $rows = $record['subjects'];
        $rows[0]['code'] = 'COMSCI 1100';
        $this->postJson('/curricula/'.$id.'/revisions', [
            'draftToken' => $page->viewData('draftToken'), 'title' => $record['label'],
            'effectiveYear' => $record['effective_year'], 'rows' => $rows,
            'expectedRevision' => $record['edit_count'], 'reviewed' => true,
        ])->assertOk()->assertJsonPath('data.id', $id);
        $this->assertSame('COMSCI 1100', $this->savedRecord($id)['subjects'][0]['code']);
    }

    public function test_pdf_prerequisite_selection_retains_original_extraction_and_validates_placement(): void
    {
        $this->mockExtraction();
        $preview = $this->extract()->assertOk()->json('data');
        $first = (string) Str::uuid();
        $rows = [
            $this->row(['source_page' => 2, 'row_key' => $first, 'prerequisite_subjects' => [], 'prerequisite_text' => '-']),
            $this->row(['source_page' => 2, 'row_key' => (string) Str::uuid(), 'code' => 'IT 1101',
                'prerequisite_subjects' => [$first], 'prerequisite_text' => 'Consent of instructor']),
        ];
        $body = ['draftToken' => $preview['token'], 'reviewed' => true, 'rows' => $rows];
        $this->postJson('/curricula/imports', $body)->assertUnprocessable()->assertJsonValidationErrors('rows.1.prerequisite_subjects');
        $body['rows'][1]['semester'] = 2;
        $id = $this->postJson('/curricula/imports', $body)->assertOk()->json('data.id');
        $saved = $this->savedRecord($id);
        $this->assertSame('-', $saved['extraction']['subjects'][0]['prerequisites']);
        $this->assertSame('-', $saved['subjects'][0]['prerequisites']);
        $this->assertSame('IT 1100; Consent of instructor', $saved['subjects'][1]['prerequisites']);
        $this->assertSame('2', $saved['subjects'][0]['units']);
    }

    public function test_pdf_draft_owner_page_and_extra_row_attributes_are_checked(): void
    {
        $this->mockExtraction();
        $preview = $this->extract()->assertOk()->json('data');
        foreach ([['source_page' => 9], ['unknown' => 'bad']] as $override) {
            $this->postJson('/curricula/imports', ['draftToken' => $preview['token'], 'reviewed' => true,
                'rows' => [$this->row(['source_page' => 2, ...$override])]])->assertUnprocessable();
        }
        $this->app['session']->migrate(true);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->postJson('/curricula/imports', ['draftToken' => $preview['token'], 'reviewed' => true, 'rows' => $preview['subjects']])
            ->assertUnprocessable()->assertJsonValidationErrors('pdf');
    }

    public function test_pdf_invalid_mime_size_and_page_range_are_rejected(): void
    {
        foreach ([
            ['pdf' => UploadedFile::fake()->create('bad.txt', 1, 'text/plain')],
            ['pdf' => UploadedFile::fake()->create('large.pdf', 2049, 'application/pdf')],
            ['startPage' => 2], ['startPage' => 4, 'endPage' => 2], ['endPage' => 151],
        ] as $override) {
            $this->extract($override)->assertUnprocessable()->assertJsonPath('success', false);
        }
        $this->assertSame([], Storage::disk('local')->files('curriculum-imports/records'));
    }

    public function test_failed_save_and_extraction_return_safe_retryable_errors(): void
    {
        $form = $this->form();
        // Services receive their helpers when they are built, so the failing PDF reader is set up first.
        $this->mock(ProgramOfStudyExtractor::class)->shouldReceive('extract')->once()->andThrow(new \RuntimeException('private PDF'));
        // A partial mock built with the real constructor (each argument from the container), so preview() keeps its services.
        $arguments = array_map(
            fn (\ReflectionParameter $parameter) => app($parameter->getType()->getName()),
            (new \ReflectionMethod(ImportStore::class, '__construct'))->getParameters(),
        );
        $store = \Mockery::mock(ImportStore::class, $arguments)->makePartial();
        $store->shouldReceive('saveManual')->once()->andThrow(new \RuntimeException('private path'));
        $this->instance(ImportStore::class, $store);
        Log::shouldReceive('error')->once()->with('Manual curriculum could not be saved.', ['exception' => 'RuntimeException']);
        $this->postJson('/curricula/manual', $form)->assertStatus(500)->assertJsonValidationErrors('rows')->assertDontSee('private path');
        Log::shouldReceive('error')->once()->with('Curriculum extraction failed.', ['exception' => 'RuntimeException']);
        $this->extract()->assertStatus(500)->assertJsonValidationErrors('pdf')->assertDontSee('private PDF');
    }

    public function test_permission_is_enforced_for_every_import_endpoint(): void
    {
        Gate::define('import-curricula', fn ($user = null) => false);
        foreach (['/curricula/create', '/curricula/import', '/curricula/majors?program='.self::BSIT] as $path) {
            $this->get($path)->assertForbidden();
        }
        foreach (['/curricula/manual', '/curricula/extract', '/curricula/imports'] as $path) {
            $this->postJson($path, [])->assertForbidden()->assertJsonPath('success', false);
        }
        $this->get('/')->assertOk()->assertDontSee('Manual Entry');
    }

    public function test_extraction_is_rate_limited_and_post_routes_require_csrf(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/curricula/extract', [])->assertUnprocessable();
        }
        $this->postJson('/curricula/extract', [])->assertStatus(429)->assertJsonPath('success', false)
            ->assertHeader('Retry-After');
        // Laravel normally bypasses CSRF in tests; run the middleware with a non-test environment.
        $this->app->instance('env', 'local');
        $this->postJson('/curricula/manual', [])->assertStatus(419)->assertJsonPath('success', false);
    }
}
