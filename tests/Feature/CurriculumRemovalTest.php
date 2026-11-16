<?php

namespace Tests\Feature;

use App\Services\Curriculum\Catalog\CatalogRepository;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CurriculumRemovalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Retain regression coverage for the legacy withdrawal implementation.
        // Isolate storage behavior; the role matrix is covered by access tests.
        Gate::define('curricula.remove', fn ($user) => true);
    }

    public function test_html_confirmation_form_removes_without_javascript_and_redirects(): void
    {
        Storage::fake('local');
        $id = 'manual-'.str_repeat('c', 64);
        $path = 'curriculum-imports/records/'.$id.'.json';
        Storage::disk('local')->put($path, json_encode(['id' => $id, 'subjects' => []]));
        $markup = view('curriculum.shared.catalog.partials.remove-button', ['record' => [
            'id' => $id, 'imported' => true, 'version' => 1, 'label' => 'Review <title>',
        ]])->render();
        $this->assertStringContainsString('data-removal-confirmation', $markup);
        $this->assertStringContainsString('name="_method" value="DELETE"', $markup);
        $this->assertStringContainsString('name="_token"', $markup);
        $this->assertStringContainsString('action="/curricula/'.$id.'"', $markup);
        $this->assertStringContainsString('Review &lt;title&gt;', $markup);
        $this->post('/curricula/'.$id, ['_method' => 'DELETE'])
            ->assertStatus(303)->assertRedirect('/')->assertSessionHas('curriculum-imported');
        $this->assertNotEmpty(json_decode(Storage::disk('local')->get($path), true)['removed_at']);
        $this->get('/')->assertOk()->assertDontSee('Confirm removal');
    }

    public function test_removal_is_idempotent_and_preserves_private_source_files(): void
    {
        Storage::fake('local');
        $disk = Storage::disk('local');
        foreach (['manual', 'import'] as $kind) {
            $id = $kind.'-'.str_repeat('a', 64);
            $path = 'curriculum-imports/records/'.$id.'.json';
            $disk->put($path, json_encode(['id' => $id, 'subjects' => [['title' => 'Original title']]]));
            $disk->put('curriculum-imports/sources/'.$id.'.pdf', 'original bytes');
            $this->deleteJson('/curricula/'.$id)->assertOk()->assertJsonPath('success', true);
            $first = $disk->get($path);
            $record = json_decode($first, true);
            $this->assertNotEmpty($record['removed_at']);
            $this->assertSame('Original title', $record['subjects'][0]['title']);
            $this->deleteJson('/curricula/'.$id)->assertOk();
            $this->assertSame($first, $disk->get($path));
            $this->assertSame('original bytes', $disk->get('curriculum-imports/sources/'.$id.'.pdf'));
        }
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
            Storage::disk('local')->put('curriculum-imports/records/'.$id.'.json', json_encode(['id' => $id, 'subjects' => []]));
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
}
