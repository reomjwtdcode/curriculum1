<?php

namespace Tests\Feature;

use App\Services\Curriculum\Catalog\CatalogComparison;
use App\Services\Curriculum\Catalog\CatalogExplorer;
use App\Services\Curriculum\Catalog\CatalogRepository;
use App\Services\Curriculum\Import\ImportStore;
use App\Services\Curriculum\Validation\ChecklistRows;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CurriculumManualEntryTest extends TestCase
{
    private const BSIT = 'bachelor-of-science-in-information-technology';
    private const AGRICULTURE = 'bachelor-of-science-in-agriculture';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Cache::flush();
    }

    private function row(array $overrides = []): array
    {
        return array_replace([
            'code' => 'IT 1100', 'title' => 'Original  Title', 'units' => '3',
            'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => '-',
            'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
            'elective_group' => '', 'source_page' => null,
        ], $overrides);
    }

    private function metadata(array $overrides = []): array
    {
        return array_replace([
            'program' => self::BSIT, 'title' => 'Manually entered curriculum',
            'effectiveYear' => '', 'sourceReference' => 'Contents Noted reference',
        ], $overrides);
    }

    public function test_saving_repeated_elective_slots_preserves_options_and_counts_only_slots(): void
    {
        $slot = $this->row(['code' => 'ITELEC 4____', 'entry_type' => 'Elective slot', 'title' => 'IT Elective 1']);
        $option = $this->row(['code' => 'ITELEC 4100', 'entry_type' => 'Elective option',
            'year_level' => null, 'semester' => null, 'elective_group' => 'Professional electives', 'specialization' => 'Software']);
        $id = app(ImportStore::class)->saveManual((string) Str::uuid(), 'owner', $this->metadata(), [
            $slot, [...$slot, 'title' => 'IT Elective 2', 'semester' => 2],
            $option, [...$option, 'specialization' => 'Networks'],
        ]);
        $data = app(CatalogExplorer::class)->decorate(app(CatalogRepository::class)->load());
        $curriculum = collect($data['curricula'])->firstWhere('id', $id);
        $this->assertEquals(6, $curriculum['total_units']);
        $this->assertSame(2, $curriculum['subject_count']);
        $grouped = app(CatalogExplorer::class)->groupChecklist($data['subjects'], $id);
        $this->assertSame(2, $grouped['electiveOptionCount']);
        $this->assertCount(2, $grouped['electiveOptions']);
        $this->get('/?curriculum='.$id)->assertOk()->assertSee('IT Elective 1')->assertSee('IT Elective 2');
    }

    public function test_unit_limits_are_enforced_for_every_field_before_saving(): void
    {
        foreach (['units', 'lecture_units', 'laboratory_units'] as $field) {
            foreach (['', null, 'abc', '1.5', 1.5, '1.0', '1e1', '+1', '-1', '<>', '-', '001', '100', '13', 13, true, ['3']] as $value) {
                try {
                    app(ImportStore::class)->saveManual(
                        (string) Str::uuid(),
                        'owner',
                        $this->metadata(),
                        [$this->row([$field => $value])],
                    );
                    $this->fail('Invalid unit input was accepted.');
                } catch (ValidationException $exception) {
                    $this->assertArrayHasKey('rows.0.'.$field, $exception->errors());
                }
            }
        }
        $this->assertSame([], Storage::disk('local')->files('curriculum-imports/records'));
        foreach ([0, 1, 9, 10, 12] as $units) {
            $rows = app(\App\Services\Curriculum\Validation\ChecklistUnits::class)->validate([
                ['units' => $units, 'lecture_units' => $units, 'laboratory_units' => 0],
            ], calculate: true);
            $this->assertSame((string) $units, $rows[0]['units']);
        }
        $this->expectException(ValidationException::class);
        app(\App\Services\Curriculum\Validation\ChecklistUnits::class)->validate([
            ['units' => 12, 'lecture_units' => 12, 'laboratory_units' => 1],
        ], calculate: true);
    }

    public function test_retries_do_not_duplicate_or_overwrite_and_new_forms_remain_independent_version_one(): void
    {
        $store = app(ImportStore::class);
        $token = (string) Str::uuid();
        $id = $store->saveManual($token, 'owner', $this->metadata(), [$this->row()]);
        $this->assertSame($id, $store->saveManual($token, 'owner', $this->metadata(), [$this->row(['units' => '9'])]));
        $nextId = $store->saveManual((string) Str::uuid(), 'owner', $this->metadata(), [$this->row()]);
        $this->assertNotSame($id, $nextId);
        $records = collect(app(CatalogRepository::class)->load()['curricula'])->where('source_kind', 'manual');
        $this->assertCount(2, $records);
        // Both forms are independent draft proposals; versions are assigned on OLOI approval.
        $this->assertSame([null], $records->pluck('version')->unique()->values()->all());
        $record = $this->savedRecord($id);
        $this->assertSame('3', $record['subjects'][0]['units']);
    }

    public function test_service_rejects_invalid_rows_even_when_called_without_the_form(): void
    {
        $cases = [
            [[], ['rows']],
            [[$this->row(['code' => '', 'title' => '', 'units' => -1])], ['rows.0.code', 'rows.0.title', 'rows.0.units']],
            [[$this->row(['units' => ['wrong type']])], ['rows.0.units']],
            [[$this->row(['lecture_units' => '-1'])], ['rows.0.lecture_units']],
            [[$this->row(['laboratory_units' => '3 hours'])], ['rows.0.laboratory_units']],
            [[$this->row(['lecture_units' => '', 'laboratory_units' => '-'])], ['rows.0.laboratory_units']],
            [[$this->row(['lecture_units' => '99', 'laboratory_units' => '2'])], ['rows.0.lecture_units']],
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
                app(ImportStore::class)->saveManual((string) Str::uuid(), 'owner', $this->metadata(), $rows);
                $this->fail('Invalid rows must not be saved.');
            } catch (ValidationException $exception) {
                foreach ($fields as $field) {
                    $this->assertArrayHasKey($field, $exception->errors());
                }
            }
        }
        $this->assertSame([], Storage::disk('local')->files('curriculum-imports/records'));
    }

    public function test_prerequisite_references_reject_self_same_later_missing_and_duplicate_subjects(): void
    {
        $first = (string) Str::uuid();
        $current = (string) Str::uuid();
        $later = (string) Str::uuid();
        $linked = fn ($key, $overrides = []) => $this->row([
            'row_key' => $key, 'prerequisite_subjects' => [], 'prerequisite_text' => '', ...$overrides,
        ]);
        $rows = [
            $linked($first, ['semester' => 1]),
            $linked($current, ['code' => 'IT 1101', 'semester' => 2]),
            $linked($later, ['code' => 'IT 1102', 'semester' => 3]),
        ];
        $cases = [
            [1, ['prerequisite_subjects' => [$current]], 'prerequisite_subjects'],
            [1, ['prerequisite_subjects' => [$later]], 'prerequisite_subjects'],
            [1, ['prerequisite_subjects' => [(string) Str::uuid()]], 'prerequisite_subjects'],
            [1, ['prerequisite_subjects' => [$first, $first]], 'prerequisite_subjects'],
            [1, ['prerequisite_subjects' => [$first], 'semester' => 1], 'prerequisite_subjects'],
            [1, ['prerequisite_subjects' => [$first], 'year_level' => null, 'entry_type' => 'Elective option', 'elective_group' => 'Options'], 'prerequisite_subjects'],
            [1, ['row_key' => $first], 'row_key'],
            [1, ['prerequisite_subjects' => 'IT 1100'], 'prerequisite_subjects'],
            [1, ['prerequisite_subjects' => [123]], 'prerequisite_subjects.0'],
            [1, ['prerequisite_text' => str_repeat('x', 2001)], 'prerequisite_text'],
        ];
        foreach ($cases as [$index, $overrides, $field]) {
            $invalid = $rows;
            $invalid[$index] = array_replace($invalid[$index], $overrides);
            try {
                app(ChecklistRows::class)->validate($invalid);
                $this->fail('Invalid prerequisite selection must be rejected.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey("rows.$index.$field", $exception->errors());
            }
        }
        $rows[1]['prerequisite_subjects'] = [$first];
        $rows[0]['entry_type'] = 'Elective option';
        $rows[0]['elective_group'] = 'Options';
        $this->expectException(ValidationException::class);
        app(ChecklistRows::class)->validate($rows);
    }

    public function test_structured_prerequisite_text_preserves_blank_null_dash_and_length_limits(): void
    {
        $checklistRows = app(ChecklistRows::class);
        foreach (['', null, '-', '  Consent of instructor  '] as $text) {
            $row = $this->row(['row_key' => (string) Str::uuid(), 'prerequisite_subjects' => [], 'prerequisite_text' => $text]);
            $this->assertSame($text, $checklistRows->validate([$row])[0]['prerequisites']);
        }
        $first = (string) Str::uuid();
        $rows = [
            $this->row(['row_key' => $first, 'prerequisite_subjects' => [], 'prerequisite_text' => '']),
            $this->row(['row_key' => (string) Str::uuid(), 'semester' => 2, 'prerequisite_subjects' => [$first], 'prerequisite_text' => str_repeat('x', 1999)]),
        ];
        try {
            $checklistRows->validate($rows);
            $this->fail('Combined prerequisite text must respect the limit.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rows.1.prerequisite_subjects', $exception->errors());
        }
        unset($rows[0]['prerequisite_subjects']);
        try {
            $checklistRows->validate($rows);
            $this->fail('Partial prerequisite structure must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rows.0.prerequisite_subjects', $exception->errors());
        }
    }

    public function test_manual_service_revalidates_program_and_optional_metadata(): void
    {
        $this->expectException(ValidationException::class);
        app(ImportStore::class)->saveManual(
            (string) Str::uuid(),
            'owner',
            $this->metadata(['program' => 'invented']),
            [$this->row()]
        );
    }

    public function test_manual_curricula_support_filtering_history_and_spelling_level_comparison(): void
    {
        $store = app(ImportStore::class);
        $first = $store->saveManual((string) Str::uuid(), 'owner', $this->metadata(), [$this->row()]);
        $second = $store->saveManual(
            (string) Str::uuid(),
            'owner',
            $this->metadata(['program' => self::AGRICULTURE, 'effectiveYear' => '2026-2027']),
            [$this->row(['title' => 'Original  Tittle'])]
        );
        $explorer = app(CatalogExplorer::class);
        $data = $explorer->decorate(app(CatalogRepository::class)->load());
        $filtered = $explorer->filterSubjects($data['subjects'], ['program' => self::AGRICULTURE, 'effectiveYear' => '2026-2027']);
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

    public function test_source_text_is_escaped_when_the_saved_curriculum_is_viewed(): void
    {
        $id = app(ImportStore::class)->saveManual(
            (string) Str::uuid(),
            'owner',
            $this->metadata(['sourceReference' => '<script>alert(1)</script>']),
            [$this->row(['title' => '<b>Title</b>'])]
        );
        $this->get('/?curriculum='.$id)->assertOk()
            ->assertSee('<script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('<b>Title</b>')->assertDontSee('<b>Title</b>', false);
    }
}
