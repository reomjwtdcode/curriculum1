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

/** Cleanup Step 3: status, version, series_id and program_key columns mirror source_record. */
class CurriculumRecordColumnsTest extends TestCase
{
    private const PROGRAM = 'bachelor-of-science-in-agriculture';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_saving_a_record_keeps_the_columns_equal_to_the_json(): void
    {
        $id = app(ImportStore::class)->saveManual((string) Str::uuid(), 'owner', [
            'program' => self::PROGRAM, 'title' => 'Columns test',
        ], [[
            'code' => 'AGRI 1100', 'title' => 'Course', 'units' => '3', 'lecture_units' => '3', 'laboratory_units' => '0',
            'prerequisites' => '-', 'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
            'elective_group' => '', 'source_page' => null,
        ]]);
        $this->assertColumnsMatchJson(CurriculumProposal::where('record_id', $id)->firstOrFail());
        $proposal = CurriculumProposal::where('record_id', $id)->firstOrFail();
        $this->assertSame(['draft', null, $id, self::PROGRAM],
            [$proposal->status, $proposal->version, $proposal->series_id, $proposal->program_key]);

        // Changing the JSON updates the columns on save.
        $this->changeSavedRecord($id, ['approval_status' => 'submitted', 'version' => 3, 'series_id' => 'manual-'.str_repeat('e', 64)]);
        $this->assertColumnsMatchJson(CurriculumProposal::where('record_id', $id)->firstOrFail());

        // Setting a column directly cannot make it disagree with the JSON: the JSON wins on save.
        $proposal = CurriculumProposal::where('record_id', $id)->firstOrFail();
        $proposal->status = 'approved';
        $proposal->version = 99;
        $proposal->save();
        $proposal->refresh();
        $this->assertSame('submitted', $proposal->status);
        $this->assertSame(3, $proposal->version);
        $this->assertColumnsMatchJson($proposal);
    }

    public function test_saving_a_publication_keeps_the_columns_equal_to_the_json(): void
    {
        $publication = $this->publication('manual-'.str_repeat('1', 64), ['approval_status' => 'approved', 'version' => 2]);
        $this->assertColumnsMatchJson($publication->fresh());
        $publication->source_record = [...$publication->source_record, 'approval_status' => 'draft', 'approval_reset_at' => now()->toIso8601String()];
        $publication->save();
        $this->assertColumnsMatchJson($publication->fresh());
        $this->assertSame('draft', $publication->fresh()->status);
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

    private function assertColumnsMatchJson(CurriculumProposal|CurriculumPublication $row): void
    {
        $record = $row->source_record;
        $this->assertSame($record['approval_status'] ?? 'draft', $row->status);
        $this->assertSame(isset($record['version']) ? (int) $record['version'] : null, $row->version);
        $this->assertSame($record['series_id'] ?? $row->record_id, $row->series_id);
        $this->assertSame($record['program_id'] ?? null, $row->program_key);
    }

    private function proposal(string $id, string $status): void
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
