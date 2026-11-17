<?php

namespace Tests\Feature;

use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Services\Curriculum\Approval\ApprovalListService;
use App\Services\Curriculum\Import\ImportStore;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Cleanup Step 3 added the status, version, series_id and program_key columns.
 * Cleanup Step 7 made them the only copy: the four fields are no longer stored in source_record.
 */
class CurriculumRecordColumnsTest extends TestCase
{
    private const PROGRAM = 'bachelor-of-science-in-agriculture';

    private const STEP7_MIGRATION = 'migrations/cais/2026_11_17_000001_remove_column_fields_from_source_record.php';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_saving_stores_the_four_fields_only_in_columns_and_record_adds_them_back(): void
    {
        $id = $this->manualProposal();
        $proposal = CurriculumProposal::where('record_id', $id)->firstOrFail();
        $this->assertJsonHasNoColumnFields($proposal);
        $this->assertSame(
            ['draft', null, $id, self::PROGRAM],
            [$proposal->status, $proposal->version, $proposal->series_id, $proposal->program_key]
        );
        $record = $proposal->record();
        $this->assertSame(['draft', null, self::PROGRAM], [$record['approval_status'], $record['version'], $record['program_id']]);
        // A curriculum that starts its own series has no series_id in its record, as before Step 7.
        $this->assertArrayNotHasKey('series_id', $record);

        // Writing the fields in the array (the way services do) moves them into the columns.
        $series = 'manual-'.str_repeat('e', 64);
        $this->changeSavedRecord($id, ['approval_status' => 'submitted', 'version' => 3, 'series_id' => $series]);
        $proposal = CurriculumProposal::where('record_id', $id)->firstOrFail();
        $this->assertJsonHasNoColumnFields($proposal);
        $this->assertSame(['submitted', 3, $series], [$proposal->status, $proposal->version, $proposal->series_id]);
        $this->assertSame($series, $proposal->record()['series_id']);

        // The columns are the source of truth: setting one directly is kept.
        $proposal->status = 'returned';
        $proposal->save();
        $this->assertSame('returned', $proposal->fresh()->record()['approval_status']);
    }

    public function test_a_save_that_does_not_mention_the_status_keeps_it(): void
    {
        $id = $this->manualProposal();
        $this->changeSavedRecord($id, ['approval_status' => 'submitted', 'version' => 2]);
        $proposal = CurriculumProposal::where('record_id', $id)->firstOrFail();
        // Only the JSON is replaced, without any of the four fields.
        $proposal->source_record = [...$proposal->source_record, 'label' => 'Renamed'];
        $proposal->save();
        $proposal = $proposal->fresh();
        $this->assertSame(['submitted', 2, 'Renamed'], [$proposal->status, $proposal->version, $proposal->record()['label']]);
    }

    public function test_the_status_can_never_be_set_to_null(): void
    {
        $id = $this->manualProposal();
        $this->changeSavedRecord($id, ['approval_status' => 'submitted']);

        // Through the record array, the way services write.
        $proposal = CurriculumProposal::where('record_id', $id)->firstOrFail();
        $this->assertNullStatusRejected(function () use ($proposal) {
            $proposal->source_record = [...$proposal->record(), 'approval_status' => null, 'label' => 'Must not be saved'];
            $proposal->save();
        });
        // Directly on the column.
        $proposal = CurriculumProposal::where('record_id', $id)->firstOrFail();
        $this->assertNullStatusRejected(function () use ($proposal) {
            $proposal->status = null;
            $proposal->save();
        });
        // Nothing was saved: the status and the label are unchanged.
        $saved = CurriculumProposal::where('record_id', $id)->firstOrFail();
        $this->assertSame('submitted', $saved->status);
        $this->assertNotSame('Must not be saved', $saved->record()['label']);

        // A new row with a null status is not created either.
        $newId = 'manual-'.str_repeat('f', 64);
        $this->assertNullStatusRejected(fn () => $this->proposal($newId, null));
        $this->assertFalse(CurriculumProposal::where('record_id', $newId)->exists());
    }

    public function test_saving_a_publication_moves_the_fields_into_columns(): void
    {
        $publication = $this->publication('manual-'.str_repeat('1', 64), ['approval_status' => 'approved', 'version' => 2]);
        $this->assertJsonHasNoColumnFields($publication->fresh());
        $this->assertSame(['approved', 2], [$publication->fresh()->status, $publication->fresh()->version]);
        $publication->source_record = [...$publication->record(), 'approval_status' => 'draft', 'approval_reset_at' => now()->toIso8601String()];
        $publication->save();
        $this->assertJsonHasNoColumnFields($publication->fresh());
        $this->assertSame('draft', $publication->fresh()->status);
        $this->assertSame(2, $publication->fresh()->record()['version']);
    }

    public function test_step7_migration_removes_the_json_copies_and_down_restores_them(): void
    {
        $this->withStep3Tables(function () {
            $series = 'manual-'.str_repeat('a', 64);
            $revision = 'manual-'.str_repeat('b', 64);
            DB::table('curriculum_publications')->insert([
                $this->oldRow(
                    $series,
                    ['label' => 'V1', 'approval_status' => 'approved', 'version' => 1, 'program_id' => self::PROGRAM],
                    'approved',
                    1,
                    $series,
                    self::PROGRAM
                ),
                $this->oldRow(
                    $revision,
                    ['label' => 'V2', 'approval_status' => 'approved', 'version' => '2', 'series_id' => $series, 'program_id' => self::PROGRAM],
                    'approved',
                    2,
                    $series,
                    self::PROGRAM
                ),
            ]);
            // A draft whose JSON never had a status key (the column default is 'draft').
            DB::table('curriculum_proposals')->insert([
                $this->oldRow(
                    'manual-'.str_repeat('c', 64),
                    ['label' => 'Draft', 'version' => null, 'program_id' => 'other-program'],
                    'draft',
                    null,
                    'manual-'.str_repeat('c', 64),
                    'other-program'
                ),
            ]);

            (require database_path(self::STEP7_MIGRATION))->up();

            $json = fn (string $table) => DB::table($table)->orderBy('id')->pluck('source_record')
                ->map(fn ($value) => json_decode($value, true))->all();
            $this->assertSame([['label' => 'V1'], ['label' => 'V2']], $json('curriculum_publications'));
            $this->assertSame([['label' => 'Draft']], $json('curriculum_proposals'));
            // The columns are untouched.
            $this->assertEquals(
                ['approved', 2, $series, self::PROGRAM],
                array_values((array) DB::table('curriculum_publications')->where('record_id', $revision)->first(['status', 'version', 'series_id', 'program_key']))
            );

            (require database_path(self::STEP7_MIGRATION))->down();

            [$first, $second] = $json('curriculum_publications');
            $this->assertSame(['label' => 'V1', 'approval_status' => 'approved', 'version' => 1, 'program_id' => self::PROGRAM], $first);
            $this->assertSame(['label' => 'V2', 'approval_status' => 'approved', 'version' => 2, 'program_id' => self::PROGRAM, 'series_id' => $series], $second);
            $this->assertSame(
                [['label' => 'Draft', 'approval_status' => 'draft', 'version' => null, 'program_id' => 'other-program']],
                $json('curriculum_proposals')
            );
        });
    }

    public function test_step7_migration_changes_nothing_when_a_row_disagrees_with_its_columns(): void
    {
        $this->withStep3Tables(function () {
            $good = 'manual-'.str_repeat('a', 64);
            $bad = 'manual-'.str_repeat('b', 64);
            DB::table('curriculum_publications')->insert([
                $this->oldRow(
                    $good,
                    ['label' => 'Good', 'approval_status' => 'approved', 'version' => 1, 'program_id' => self::PROGRAM],
                    'approved',
                    1,
                    $good,
                    self::PROGRAM
                ),
                // JSON says approved, the column says submitted.
                $this->oldRow(
                    $bad,
                    ['label' => 'Bad', 'approval_status' => 'approved', 'version' => 1, 'program_id' => self::PROGRAM],
                    'submitted',
                    1,
                    $bad,
                    self::PROGRAM
                ),
            ]);
            $before = DB::table('curriculum_publications')->orderBy('id')->pluck('source_record')->all();
            try {
                (require database_path(self::STEP7_MIGRATION))->up();
                $this->fail('The migration must stop when a row disagrees with its columns.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('curriculum_publications:'.$bad, $exception->getMessage());
                $this->assertStringNotContainsString($good, $exception->getMessage());
            }
            $this->assertSame($before, DB::table('curriculum_publications')->orderBy('id')->pluck('source_record')->all());
        });
    }

    public function test_migration_fills_the_new_columns_from_existing_json(): void
    {
        $default = config('database.default');
        config(['database.connections.backfill_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'database.default' => 'backfill_test']);
        DB::purge('backfill_test');
        try {
            // The two tables as they were before Step 3 (only the columns the migration uses).
            foreach (['curriculum_publications', 'curriculum_proposals'] as $name) {
                Schema::create($name, function (Blueprint $table) {
                    $table->id();
                    $table->string('record_id', 80)->unique();
                    $table->bigInteger('course_id');
                    $table->json('source_record');
                });
            }
            $series = 'manual-'.str_repeat('a', 64);
            DB::table('curriculum_publications')->insert([
                ['record_id' => $series, 'course_id' => 10, 'source_record' => json_encode(['approval_status' => 'approved', 'version' => 1, 'program_id' => self::PROGRAM])],
                ['record_id' => 'manual-'.str_repeat('b', 64), 'course_id' => 10, 'source_record' => json_encode(['approval_status' => 'approved', 'version' => '2', 'series_id' => $series, 'program_id' => self::PROGRAM])],
            ]);
            DB::table('curriculum_proposals')->insert([
                // A draft with no version and no status key at all.
                ['record_id' => 'manual-'.str_repeat('c', 64), 'course_id' => 10, 'source_record' => json_encode(['version' => null, 'program_id' => 'other-program'])],
            ]);

            (require database_path('migrations/cais/2026_11_16_000001_add_filter_columns_to_curriculum_records.php'))->up();

            $rows = DB::table('curriculum_publications')->orderBy('id')->get(['status', 'version', 'series_id', 'program_key']);
            $this->assertEquals(['approved', 1, $series, self::PROGRAM], array_values((array) $rows[0]));
            $this->assertEquals(['approved', 2, $series, self::PROGRAM], array_values((array) $rows[1]));
            $draft = DB::table('curriculum_proposals')->first(['status', 'version', 'series_id', 'program_key']);
            $this->assertEquals(['draft', null, 'manual-'.str_repeat('c', 64), 'other-program'], array_values((array) $draft));

            (require database_path('migrations/cais/2026_11_16_000001_add_filter_columns_to_curriculum_records.php'))->down();
            $this->assertFalse(Schema::hasColumn('curriculum_proposals', 'status'));
            $this->assertSame(1, DB::table('curriculum_proposals')->count()); // Rollback keeps the rows and their JSON.
        } finally {
            config(['database.default' => $default]);
        }
    }

    public function test_approval_list_filters_status_in_the_database_and_still_hides_replaced_drafts(): void
    {
        foreach (['draft', 'submitted', 'returned'] as $index => $status) {
            $this->proposal('manual-'.str_repeat((string) ($index + 2), 64), $status);
        }
        // A legacy unapproved publication replaced by its approved revision must stay hidden.
        $parent = 'manual-'.str_repeat('8', 64);
        $this->publication($parent, ['approval_status' => 'submitted', 'version' => 1]);
        $this->publication('manual-'.str_repeat('9', 64), ['approval_status' => 'approved', 'version' => 2,
            'series_id' => $parent, 'revision_of' => $parent]);

        $queries = [];
        DB::connection(config('curriculum.connection'))->listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });
        $listing = app(ApprovalListService::class)->listing(auth()->user(), ['status' => 'submitted'], 'submitted');

        $this->assertSame(['manual-'.str_repeat('3', 64)], collect($listing['publications']->items())->pluck('record_id')->all());
        $this->assertNotEmpty(array_filter($queries, fn ($sql) => str_contains($sql, '"status" = ?')));
    }

    /** The stored JSON (not record()) must not contain any of the four column-stored fields. */
    private function assertJsonHasNoColumnFields(CurriculumProposal|CurriculumPublication $row): void
    {
        $stored = json_decode($row->getRawOriginal('source_record'), true);
        foreach (['approval_status', 'version', 'series_id', 'program_id'] as $field) {
            $this->assertArrayNotHasKey($field, $stored, $field.' must be stored only in its column.');
        }
    }

    private function assertNullStatusRejected(callable $save): void
    {
        try {
            $save();
            $this->fail('Saving a null status must throw.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('cannot be saved with a null status', $exception->getMessage());
        }
    }

    private function manualProposal(): string
    {
        return app(ImportStore::class)->saveManual((string) Str::uuid(), 'owner', [
            'program' => self::PROGRAM, 'title' => 'Columns test',
        ], [[
            'code' => 'AGRI 1100', 'title' => 'Course', 'units' => '3', 'lecture_units' => '3', 'laboratory_units' => '0',
            'prerequisites' => '-', 'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
            'elective_group' => '', 'source_page' => null,
        ]]);
    }

    /** Runs $test against both tables as they are after Step 3 (JSON copies plus columns), in a separate database. */
    private function withStep3Tables(callable $test): void
    {
        $default = config('database.default');
        config(['database.connections.step7_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'database.default' => 'step7_test']);
        DB::purge('step7_test');
        try {
            foreach (['curriculum_publications', 'curriculum_proposals'] as $name) {
                Schema::create($name, function (Blueprint $table) {
                    $table->id();
                    $table->string('record_id', 80)->unique();
                    $table->json('source_record');
                    $table->string('status', 20)->default('draft');
                    $table->unsignedInteger('version')->nullable();
                    $table->string('series_id', 80)->nullable();
                    $table->string('program_key', 191)->nullable();
                });
            }
            $test();
        } finally {
            config(['database.default' => $default]);
        }
    }

    private function oldRow(string $id, array $json, string $status, ?int $version, string $series, ?string $program): array
    {
        return ['record_id' => $id, 'source_record' => json_encode($json), 'status' => $status,
            'version' => $version, 'series_id' => $series, 'program_key' => $program];
    }

    private function proposal(string $id, ?string $status): void
    {
        $mapping = config('curriculum_publication.programs')[self::PROGRAM];
        CurriculumProposal::create([
            'record_id' => $id, 'course_id' => $mapping['course_id'], 'major_id' => $mapping['major_id'], 'open_series_id' => $id,
            'source_record' => ['id' => $id, 'program_id' => self::PROGRAM, 'label' => 'Proposal '.$status,
                'approval_status' => $status, 'version' => null, 'is_proposal' => true, 'subjects' => []],
        ]);
    }

    private function publication(string $id, array $fields): CurriculumPublication
    {
        $mapping = config('curriculum_publication.programs')[self::PROGRAM];
        $curriculumId = DB::connection(config('curriculum.connection'))->table('tbl_curriculum')->insertGetId(['code' => $id]);

        return CurriculumPublication::create([
            'record_id' => $id, 'record_hash' => str_repeat('0', 64), 'curriculum_id' => $curriculumId,
            'course_id' => $mapping['course_id'], 'major_id' => $mapping['major_id'], 'subject_ids' => [],
            'source_record' => ['id' => $id, 'program_id' => self::PROGRAM, 'label' => 'Publication', 'subjects' => [], ...$fields],
        ]);
    }
}
