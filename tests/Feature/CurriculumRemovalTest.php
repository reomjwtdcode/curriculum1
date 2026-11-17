<?php

namespace Tests\Feature;

use App\Exceptions\CurriculumOperationFailed;
use App\Models\Cais\CurriculumProposal;
use App\Services\Curriculum\Catalog\CatalogRepository;
use App\Services\Curriculum\Revision\RemovalService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CurriculumRemovalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Removal acts on database proposal rows; the role matrix is covered by access tests.
        Gate::define('curricula.remove', fn ($user) => true);
    }

    public function test_html_confirmation_form_removes_without_javascript_and_redirects(): void
    {
        Storage::fake('local');
        $id = 'manual-'.str_repeat('c', 64);
        $this->proposal($id);
        $markup = view('curriculum.shared.catalog.partials.remove-button', ['record' => [
            'id' => $id, 'imported' => true, 'version' => 1, 'label' => 'Review <title>',
        ]])->render();
        $this->assertStringContainsString('data-removal-confirmation', $markup);
        $this->assertStringContainsString('name="_method" value="DELETE"', $markup);
        $this->assertStringContainsString('name="_token"', $markup);
        $this->assertStringContainsString('action="/curricula/'.$id.'"', $markup);
        $this->assertStringContainsString('Review &lt;title&gt;', $markup);
        $this->post('/curricula/'.$id, ['_method' => 'DELETE'])
            ->assertStatus(303)->assertRedirect('/')->assertSessionHas('curriculum-success', 'Curriculum removed from the catalog.');
        $this->assertNotNull(CurriculumProposal::where('record_id', $id)->value('removed_at'));
        $this->get('/')->assertOk()->assertDontSee('Confirm removal');
    }

    public function test_failed_html_removal_shows_the_error_on_the_catalog(): void
    {
        Storage::fake('local');
        $id = 'manual-'.str_repeat('d', 64);
        // The service is mocked, so no saved row is needed to reach the error path.
        $this->mock(RemovalService::class)->shouldReceive('remove')->once()->andThrow(new CurriculumOperationFailed(
            'versions',
            'The curriculum could not be removed. Try again.',
            'Removal test failure.',
            new \RuntimeException('private detail'),
        ));
        Log::shouldReceive('error')->once()->with('Removal test failure.', ['exception' => 'RuntimeException']);
        $this->post('/curricula/'.$id, ['_method' => 'DELETE'])
            ->assertStatus(303)->assertRedirect('/')
            ->assertSessionHas('curriculum-error', 'The curriculum could not be removed. Try again.')
            ->assertSessionMissing('curriculum-success');
        $this->get('/')->assertOk()->assertSee('The curriculum could not be removed. Try again.');
    }

    public function test_removal_is_idempotent_and_preserves_private_source_files(): void
    {
        Storage::fake('local');
        $disk = Storage::disk('local');
        foreach (['manual', 'import'] as $kind) {
            $id = $kind.'-'.str_repeat('a', 64);
            $original = $this->proposal($id, 'Original title');
            $disk->put('curriculum-imports/sources/'.$id.'.pdf', 'original bytes');
            $this->deleteJson('/curricula/'.$id)->assertOk()->assertJsonPath('success', true);
            $removed = CurriculumProposal::where('record_id', $id)->firstOrFail();
            $this->assertNotNull($removed->removed_at);
            // Removal only marks the row; the saved record content is kept unchanged.
            $this->assertSameRecord($original, $removed->record());
            $this->deleteJson('/curricula/'.$id)->assertOk();
            $again = CurriculumProposal::where('record_id', $id)->firstOrFail();
            $this->assertEquals($removed->removed_at, $again->removed_at);
            $this->assertSameRecord($original, $again->record());
            $this->assertSame('original bytes', $disk->get('curriculum-imports/sources/'.$id.'.pdf'));
        }
        $this->assertSame([], $disk->files('curriculum-imports/records'));
        $this->assertSame([], app(CatalogRepository::class)->load()['curricula']);
        $this->assertSame([], app(CatalogRepository::class)->load()['subjects']);
    }

    public function test_deletion_retains_catalog_filters_for_forms_and_json_without_accepting_redirect_urls(): void
    {
        Storage::fake('local');
        $filters = ['view' => 'curricula', 'college' => 'agriculture', 'department' => 'agriculture:animal-science',
            'program' => 'bachelor-of-science-in-agriculture', 'status' => 'draft', 'scope' => 'all',
            'sort' => 'name_asc', 'keyword' => 'A & B', 'page' => '2'];
        foreach (['selected', 'all'] as $scope) {
            $id = 'manual-'.hash('sha256', $scope);
            $this->proposal($id);
            $markup = view('curriculum.shared.catalog.partials.remove-button', [
                'record' => ['id' => $id, 'imported' => true, 'version' => 1, 'label' => 'Filtered record'],
                'state' => [...$filters, 'curriculum' => $id, 'left' => $id, 'history' => 'old-subject'],
            ])->render();
            $this->assertSame(2, substr_count($markup, 'name="return_filters[college]"'));
            $this->assertStringNotContainsString('return_filters[curriculum]', $markup);
            $this->assertStringNotContainsString('return_filters[left]', $markup);
            $payload = ['scope' => $scope, 'versions' => [$id], 'return_filters' => $filters];
            $target = route('curricula.index', $filters, false);
            $this->post('/curricula/'.$id, ['_method' => 'DELETE', ...$payload])
                ->assertStatus(303)->assertRedirect($target);
            $this->deleteJson('/curricula/'.$id, $payload)->assertOk()->assertJsonPath('data.redirect', $target);
            $this->deleteJson('/curricula/'.$id, ['return_filters' => ['redirect' => 'https://example.com']])
                ->assertUnprocessable()->assertJsonValidationErrors('return_filters');
            $this->deleteJson('/curricula/'.$id, ['return_filters' => ['college' => ['nested']]])
                ->assertUnprocessable()->assertJsonValidationErrors('return_filters.college');
        }
    }

    public function test_unknown_ids_disabled_feature_and_denied_permissions_cannot_remove_records(): void
    {
        Storage::fake('local');
        $url = '/curricula/manual-'.str_repeat('b', 64);
        $this->deleteJson($url)->assertNotFound();
        $this->deleteJson('/curricula/bsit-checklist-baseline')->assertNotFound();
        config(['curriculum.temporary_removal_enabled' => false]);
        $this->deleteJson($url)->assertForbidden();
        config(['curriculum.temporary_removal_enabled' => true]);
        Gate::define('curricula.remove', fn ($user = null) => false);
        $this->deleteJson($url)->assertForbidden();
    }

    public function test_removal_requires_csrf(): void
    {
        $this->app->instance('env', 'local');
        $this->deleteJson('/curricula/manual-'.str_repeat('a', 64))->assertStatus(419);
    }

    /** Creates an open draft proposal row (the database record removal acts on) and returns its record. */
    private function proposal(string $id, string $title = 'Course'): array
    {
        $program = 'bachelor-of-science-in-agriculture';
        $mapping = config('curriculum_publication.programs')[$program];
        $record = ['id' => $id, 'program_id' => $program, 'label' => 'Removal test', 'version' => null,
            'approval_status' => 'draft', 'is_proposal' => true, 'source' => ['kind' => 'manual'],
            'subjects' => [['title' => $title]]];
        CurriculumProposal::create([
            'record_id' => $id, 'course_id' => $mapping['course_id'], 'major_id' => $mapping['major_id'],
            'open_series_id' => $id, 'source_record' => $record,
        ]);

        return $record;
    }
}
