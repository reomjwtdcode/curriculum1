<?php

namespace Tests\Feature;

use App\Services\Curriculum\CatalogExplorer;
use App\Services\Curriculum\CatalogComparison;
use App\Services\Curriculum\CatalogRepository;
use App\Services\Curriculum\CurriculumImportStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CurriculumManualEntryTest extends TestCase {
    private const BSIT = 'bachelor-of-science-in-information-technology';
    private const AGRICULTURE = 'bachelor-of-science-in-agriculture';

    protected function setUp(): void {
        parent::setUp();
        Storage::fake('local');
        Cache::flush();
    }

    private function row(array $overrides = []): array {
        return array_replace([
            'code' => 'IT 101', 'title' => 'Original  Title', 'units' => '2.5',
            'lecture_units' => '2', 'laboratory_units' => '', 'prerequisites' => '-',
            'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
            'elective_group' => '', 'source_page' => null,
        ], $overrides);
    }

    private function metadata(array $overrides = []): array {
        return array_replace([
            'program' => self::BSIT, 'title' => 'Manually entered curriculum',
            'effectiveYear' => '', 'sourceReference' => 'Contents Noted reference',
        ], $overrides);
    }

    public function test_retries_do_not_duplicate_or_overwrite_and_new_forms_remain_independent_version_one(): void {
        $store = app(CurriculumImportStore::class);
        $token = (string) Str::uuid();
        $id = $store->saveManual($token, 'owner', $this->metadata(), [$this->row()]);
        $this->assertSame($id, $store->saveManual($token, 'owner', $this->metadata(), [$this->row(['units' => '9'])]));
        $nextId = $store->saveManual((string) Str::uuid(), 'owner', $this->metadata(), [$this->row()]);
        $this->assertNotSame($id, $nextId);
        $records = collect(app(CatalogRepository::class)->load()['curricula'])->where('source_kind', 'manual');
        $this->assertCount(2, $records);
        $this->assertSame([1], $records->pluck('version')->unique()->values()->all());
        $record = json_decode(Storage::disk('local')->get('curriculum-imports/records/'.$id.'.json'), true);
        $this->assertSame('2.5', $record['subjects'][0]['units']);
    }

    public function test_service_rejects_invalid_rows_even_when_called_without_the_form(): void {
        $cases = [
            [[], ['rows']],
            [[$this->row(['code' => '', 'title' => '', 'units' => -1])], ['rows.0.code', 'rows.0.title', 'rows.0.units']],
            [[$this->row(['units' => ['wrong type']])], ['rows.0.units']],
            [[$this->row(['year_level' => null, 'semester' => 5])], ['rows.0.semester']],
            [[$this->row(['year_level' => null, 'semester' => null])], ['rows.0.year_level', 'rows.0.semester']],
            [[$this->row(['source_page' => 2])], ['rows.0.source_page']],
            [[$this->row(['version' => 9])], ['rows.0']],
            [[$this->row(['entry_type' => 'unknown'])], ['rows.0.entry_type']],
            [[$this->row(['entry_type' => 'Elective option'])], ['rows.0.elective_group']],
            [[$this->row(['entry_type' => 'Elective option', 'elective_group' => 'Options'])], ['rows']],
            [array_fill(0, 501, $this->row()), ['rows']],
        ];
        foreach ($cases as [$rows, $fields]) {
            try {
                app(CurriculumImportStore::class)->saveManual((string) Str::uuid(), 'owner', $this->metadata(), $rows);
                $this->fail('Invalid rows must not be saved.');
            } catch (ValidationException $exception) {
                foreach ($fields as $field) {
                    $this->assertArrayHasKey($field, $exception->errors());
                }
            }
        }
        $this->assertSame([], Storage::disk('local')->files('curriculum-imports/records'));
    }

    public function test_manual_service_revalidates_program_and_optional_metadata(): void {
        $this->expectException(ValidationException::class);
        app(CurriculumImportStore::class)->saveManual((string) Str::uuid(), 'owner',
            $this->metadata(['program' => 'invented']), [$this->row()]);
    }

    public function test_manual_curricula_support_filtering_history_and_spelling_level_comparison(): void {
        $store = app(CurriculumImportStore::class);
        $first = $store->saveManual((string) Str::uuid(), 'owner', $this->metadata(), [$this->row()]);
        $second = $store->saveManual((string) Str::uuid(), 'owner',
            $this->metadata(['program' => self::AGRICULTURE, 'effectiveYear' => '2026']),
            [$this->row(['title' => 'Original  Tittle'])]);
        $explorer = app(CatalogExplorer::class);
        $data = $explorer->decorate(app(CatalogRepository::class)->load());
        $filtered = $explorer->filterSubjects($data['subjects'], ['program' => self::AGRICULTURE, 'effectiveYear' => '2026']);
        $this->assertCount(1, $filtered);
        $this->assertSame($second, $filtered[0]['curriculum_id']);
        $left = collect($data['subjects'])->where('curriculum_id', $first)->values()->all();
        $comparison = app(CatalogComparison::class)->compare($left, $filtered);
        $this->assertSame(1, $comparison['counts']['changed']);
        $this->assertSame(['title' => 'Descriptive title'], $comparison['rows'][0]['differences']);
        $history = app(CatalogComparison::class)->history($data['subjects'], CatalogComparison::identity($left[0]));
        $this->assertCount(2, $history['records']);
        $this->assertSame(['title' => 'Descriptive title'], $history['differences']);
        $this->get('/?view=compare&left='.$first.'&right='.$second)->assertOk()->assertSee('Original  Tittle');
    }

    public function test_source_text_is_escaped_when_the_saved_curriculum_is_viewed(): void {
        $id = app(CurriculumImportStore::class)->saveManual((string) Str::uuid(), 'owner',
            $this->metadata(['sourceReference' => '<script>alert(1)</script>']),
            [$this->row(['title' => '<b>Title</b>'])]);
        $this->get('/?curriculum='.$id)->assertOk()
            ->assertSee('<script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('<b>Title</b>')->assertDontSee('<b>Title</b>', false);
    }

}
