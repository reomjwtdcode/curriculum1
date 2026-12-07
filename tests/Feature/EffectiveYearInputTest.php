<?php

namespace Tests\Feature;

use App\Services\Curriculum\Publication\Publisher;
use App\Services\Curriculum\Validation\EffectiveYear;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Effective year is a dropdown of school years (Dec 2, 2026): 2024-2025 up to at least 2035-2036, or
 * "Not confirmed". The list stays two school years ahead after that. The server accepts only a listed year or blank.
 */
class EffectiveYearDropdownTest extends TestCase
{
    private const BSIT = 'bachelor-of-science-in-information-technology';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Cache::flush();
        $this->withCredentials();
        $this->travelTo(Carbon::parse('2026-12-02'));
    }

    private function form(array $overrides = []): array
    {
        $response = $this->get('/curricula/create')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());

        return array_replace([
            'draftToken' => $response->viewData('draftToken'), 'program' => self::BSIT,
            'major' => '', 'title' => 'Manual curriculum', 'effectiveYear' => '', 'sourceReference' => '',
            'rows' => [[
                'code' => 'IT 1100', 'title' => 'Introduction to Computing', 'units' => '3',
                'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => '-',
                'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
                'elective_group' => '', 'source_page' => null,
            ]],
            'reviewed' => true,
        ], $overrides);
    }

    public function test_the_list_runs_from_2024_2025_to_2035_2036(): void
    {
        $options = app(EffectiveYear::class)->options();

        $this->assertSame('2024-2025', $options[0]);
        $this->assertSame('2035-2036', end($options));
        $this->assertCount(12, $options);
    }

    public function test_the_list_stays_two_school_years_ahead_after_2033(): void
    {
        $this->travelTo(Carbon::parse('2040-01-15'));
        $options = app(EffectiveYear::class)->options();

        $this->assertSame('2024-2025', $options[0]);
        $this->assertSame('2042-2043', end($options));
    }

    public function test_both_entry_forms_show_a_dropdown_of_school_years(): void
    {
        foreach (['/curricula/create' => 'manual-year', '/curricula/import' => 'import-year'] as $url => $id) {
            $html = $this->get($url)->assertOk()
                ->assertDontSee('placeholder="Enter only if confirmed"', false)
                ->assertDontSee('value="2023-2024"', false)
                ->assertDontSee('value="2036-2037"', false)
                ->getContent();
            $this->assertMatchesRegularExpression('/<select\s+id="'.$id.'"\s+name="effectiveYear"/', $html);
            $this->assertStringContainsString('<option value="">Not confirmed</option>', $html);
            $this->assertMatchesRegularExpression('/<option value="2024-2025"\s*>2024-2025<\/option>/', $html);
            $this->assertMatchesRegularExpression('/<option value="2035-2036"\s*>2035-2036<\/option>/', $html);
        }
    }

    public function test_a_saved_year_is_selected_when_the_curriculum_is_edited(): void
    {
        $id = $this->postJson('/curricula/manual', $this->form(['effectiveYear' => '2025-2026']))->assertOk()->json('data.id');

        $this->assertSame('2025-2026', $this->savedRecord($id)['effective_year']);
        $html = $this->get('/curricula/'.$id.'/edit')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="2025-2026"\s+selected\s*>2025-2026<\/option>/', $html);
        $this->assertMatchesRegularExpression('/<option value="2024-2025"\s*>2024-2025<\/option>/', $html);
    }

    public function test_a_year_outside_the_list_is_refused_everywhere_it_is_saved(): void
    {
        foreach (['2024', '2023-2024', '2036-2037', '2024-2025 (test)'] as $year) {
            $this->postJson('/curricula/manual', $this->form(['effectiveYear' => $year]))
                ->assertUnprocessable()->assertJsonValidationErrors('effectiveYear');
            $this->postJson('/curricula/extract', ['program' => self::BSIT, 'title' => 'Import', 'effectiveYear' => $year])
                ->assertUnprocessable()->assertJsonValidationErrors('effectiveYear');
            $this->postJson('/curricula/drafts', ['program' => self::BSIT, 'major' => null, 'rows' => [], 'effectiveYear' => $year])
                ->assertUnprocessable()->assertJsonValidationErrors('effectiveYear');
        }

        $id = $this->postJson('/curricula/manual', $this->form())->assertOk()->json('data.id');
        $page = $this->get('/curricula/'.$id.'/edit')->assertOk();
        $record = $page->viewData('revision');
        $this->postJson('/curricula/'.$id.'/revisions', [
            'draftToken' => $page->viewData('draftToken'), 'title' => $record['label'], 'effectiveYear' => '2024',
            'rows' => $record['subjects'], 'expectedRevision' => $record['edit_count'], 'reviewed' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('effectiveYear');

        try {
            app(Publisher::class)->plan([...$this->savedRecord($id), 'effective_year' => '2024']);
            $this->fail('A year outside the list was published.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('effective_year', $exception->errors());
        }
    }
}
