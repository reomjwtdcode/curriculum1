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
 * Effective year (Dec 7, 2026): the user types both years in two boxes. Any two four-digit years are accepted when
 * the second is later than the first (2024-2025, 2024-2026); blank means not confirmed.
 */
class EffectiveYearInputTest extends TestCase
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

    public function test_any_later_second_year_is_accepted(): void
    {
        foreach (['2018-2019', '1998-1999', '2050-2051', '2024-2026'] as $year) {
            $id = $this->postJson('/curricula/manual', $this->form(['effectiveYear' => $year]))->assertOk()->json('data.id');
            $this->assertSame($year, $this->savedRecord($id)['effective_year']);
        }
    }

    public function test_both_entry_forms_show_two_year_boxes(): void
    {
        foreach (['/curricula/create' => 'manual-year', '/curricula/import' => 'import-year'] as $url => $id) {
            $html = $this->get($url)->assertOk()
                ->assertDontSee('<select id="'.$id.'"', false)
                ->assertDontSee('<option value="">Not confirmed</option>', false)
                ->assertSee('Type both years, e.g. 2024 and 2025.')
                ->getContent();
            $this->assertMatchesRegularExpression('/<input\s+id="'.$id.'"\s+data-effective-year-first[^>]*aria-label="First year"/', $html);
            $this->assertMatchesRegularExpression('/<input\s+id="'.$id.'-second"\s+data-effective-year-second[^>]*aria-label="Second year"/', $html);
            $this->assertMatchesRegularExpression('/<input type="hidden" name="effectiveYear" value=""/', $html);
            // Pasted text is cleaned by the script, so the boxes have no maxlength that would cut it first.
            $this->assertDoesNotMatchRegularExpression('/data-effective-year-(first|second)[^>]*maxlength/', $html);
        }
    }

    public function test_the_saved_years_fill_both_boxes_when_the_curriculum_is_edited(): void
    {
        $id = $this->postJson('/curricula/manual', $this->form(['effectiveYear' => '2025-2026']))->assertOk()->json('data.id');

        $this->assertSame('2025-2026', $this->savedRecord($id)['effective_year']);
        $html = $this->get('/curricula/'.$id.'/edit')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-effective-year-first[^>]*value="2025"/', $html);
        $this->assertMatchesRegularExpression('/data-effective-year-second[^>]*value="2026"/', $html);
        $this->assertStringContainsString('name="effectiveYear" value="2025-2026"', $html);
    }

    public function test_a_bad_year_is_refused_everywhere_it_is_saved(): void
    {
        $cases = [
            ...array_fill_keys(['2018', '201', '2018-', '-2019', '201-2025', '18-19', '9999-10000', '2024-2025 (test)'], EffectiveYear::FORMAT_MESSAGE),
            ...array_fill_keys(['2027-2026', '2024-2024'], EffectiveYear::ORDER_MESSAGE),
        ];
        foreach ($cases as $year => $message) {
            $year = (string) $year;
            $error = ['effectiveYear' => $message];
            // /curricula/extract allows 5 requests a minute; a minute per value keeps the limit out of this test.
            $this->travel(61)->seconds();
            $this->postJson('/curricula/manual', $this->form(['effectiveYear' => $year]))
                ->assertUnprocessable()->assertJsonValidationErrors($error);
            $this->postJson('/curricula/extract', ['program' => self::BSIT, 'title' => 'Import', 'effectiveYear' => $year])
                ->assertUnprocessable()->assertJsonValidationErrors($error);
            $this->postJson('/curricula/drafts', ['program' => self::BSIT, 'major' => null, 'rows' => [], 'effectiveYear' => $year])
                ->assertUnprocessable()->assertJsonValidationErrors($error);
        }

        $id = $this->postJson('/curricula/manual', $this->form())->assertOk()->json('data.id');
        $page = $this->get('/curricula/'.$id.'/edit')->assertOk();
        $record = $page->viewData('revision');
        $this->postJson('/curricula/'.$id.'/revisions', [
            'draftToken' => $page->viewData('draftToken'), 'title' => $record['label'], 'effectiveYear' => '2027-2026',
            'rows' => $record['subjects'], 'expectedRevision' => $record['edit_count'], 'reviewed' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['effectiveYear' => EffectiveYear::ORDER_MESSAGE]);

        try {
            app(Publisher::class)->plan([...$this->savedRecord($id), 'effective_year' => '2024-2024']);
            $this->fail('A school year ending in its own first year was published.');
        } catch (ValidationException $exception) {
            $this->assertSame([EffectiveYear::ORDER_MESSAGE], $exception->errors()['effective_year']);
        }
    }
}
