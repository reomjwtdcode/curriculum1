<?php

namespace Tests\Feature;

use App\Models\Cais\Curriculum;
use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\CurriculumVersion;
use App\Models\Cais\Program;
use App\Models\Cais\Subject;
use App\Services\Curriculum\Publication\CurriculumPublisher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CurriculumPublicationTest extends TestCase
{
    private const PROGRAM = 'bachelor-of-science-in-agriculture';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config([
            'database.connections.publication_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'database.default' => 'publication_test', 'curriculum.connection' => 'publication_test',
            'curriculum_publication.enabled' => true,
            'curriculum_publication.programs' => [self::PROGRAM => ['course_id' => 10, 'major_id' => null]],
        ]);
        DB::purge('publication_test');
        Schema::create('tbl_course', function (Blueprint $table) {
            $table->bigInteger('course_id')->primary();
            $table->integer('college_id')->nullable();
        });
        Schema::create('tbl_major', function (Blueprint $table) {
            $table->bigInteger('major_id')->primary();
            $table->bigInteger('course_id');
        });
        Schema::create('tbl_curriculum', function (Blueprint $table) {
            $table->increments('id');
            $table->string('code');
            $table->date('approved_date')->nullable();
            $table->timestamps();
        });
        Schema::create('tbl_subjects', function (Blueprint $table) {
            $table->increments('id');
            foreach (['curriculum_id', 'course_id', 'college_id', 'units', 'year', 'semester'] as $name) {
                $table->integer($name)->nullable();
            }
            $table->string('code');
            $table->text('description')->nullable();
            $table->string('pre_req_subject')->nullable();
            $table->string('sched_id')->nullable();
            $table->timestamps();
        });
        Schema::create('curriculum_versions', function (Blueprint $table) {
            $table->id();
            $table->integer('curriculum_id');
            $table->bigInteger('course_id');
            $table->string('effective_year', 32)->nullable();
            $table->integer('version_number');
            $table->integer('status')->default(0);
            $table->timestamps();
            $table->unique(['course_id', 'effective_year', 'version_number'], 'cv_course_year_version_unique');
        });
        Schema::create('tbl_class_schedule', function (Blueprint $table) {
            $table->string('schedid')->primary();
            $table->integer('subject_code');
        });
        DB::table('tbl_course')->insert(['course_id' => 10, 'college_id' => 1]);
        DB::table('tbl_subjects')->insert(['id' => 900, 'code' => 'OLD', 'units' => 3, 'sched_id' => 'schedule-old']);
        DB::table('tbl_class_schedule')->insert(['schedid' => 'schedule-old', 'subject_code' => 900]);
        (require database_path('migrations/cais/2026_10_19_000001_add_curriculum_publications.php'))->up();
        Schema::table('curriculum_publications', fn (Blueprint $table) => $table->timestamp('removed_at')->nullable());
    }

    private function record(string $seed = 'one', array $changes = []): string
    {
        $id = 'manual-'.hash('sha256', $seed);
        $record = array_replace([
            'id' => $id, 'program_id' => self::PROGRAM, 'label' => 'Reviewed curriculum',
            'version' => 1, 'effective_year' => '2024', 'source' => ['kind' => 'manual', 'pdf_path' => null, 'reference' => null],
            'subjects' => [[
                'code' => 'TEST 101', 'title' => 'Source  title', 'units' => 3,
                'lecture_units' => '', 'laboratory_units' => '-', 'prerequisites' => 'NONE',
                'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
                'elective_group' => null, 'source_page' => null,
            ]],
        ], $changes);
        Storage::disk('local')->put('curriculum-imports/records/'.$id.'.json', json_encode($record));

        return $id;
    }

    public function test_returned_curriculum_requires_saved_corrections_before_another_approval(): void
    {
        $this->withCredentials();
        config(['curriculum_publication.catalog' => true]);
        $chair = auth()->user();
        $oloi = \App\Models\User::factory()->create();
        $oloi->assignRole('OLOI');
        $id = $this->record('corrections', [
            'college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => [],
            'approval_status' => 'returned', 'approval_remarks' => 'Correct the title.',
            'subjects' => [[
                'code' => 'TEST 101', 'title' => 'Original title', 'units' => '3',
                'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => 'None',
                'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
                'elective_group' => '', 'source_page' => null,
            ]],
        ]);
        app(CurriculumPublisher::class)->publish($id);
        $this->postJson('/curricula/'.$id.'/approval', ['action' => 'submit'])->assertUnprocessable();
        $this->get('/?curriculum='.$id)->assertOk()->assertSee('Corrections must be saved before resubmission')
            ->assertDontSee('Submit to OLOI for approval');
        $page = $this->get('/curricula/'.$id.'/edit')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $record = CurriculumPublication::where('record_id', $id)->firstOrFail()->source_record;
        $body = ['draftToken' => $page->viewData('draftToken'), 'reviewed' => true,
            'title' => $record['label'], 'effectiveYear' => $record['effective_year'], 'rows' => $record['subjects']];
        $this->postJson('/curricula/'.$id.'/revisions', $body)->assertUnprocessable()->assertSee('No changes to save');
        $body['rows'][0]['title'] = 'Corrected title';
        $saved = $this->postJson('/curricula/'.$id.'/revisions', $body)->assertOk()->json('data.id');
        $this->get('/?curriculum='.$id.'&scope=all')->assertOk()->assertSee('Open saved corrections')->assertSee($saved);
        $url = '/curricula/'.$saved.'/approval';
        $this->actingAs($oloi)->postJson($url, ['action' => 'approve'])->assertUnprocessable();
        $this->actingAs($chair)->post($url, ['action' => 'submit'])->assertRedirect();
        $this->actingAs($oloi)->get('/?curriculum='.$id.'&scope=all')->assertOk()
            ->assertSee('Review Version 2')->assertSee('Corrections have been saved and submitted to OLOI.')
            ->assertDontSee('Corrections must be saved before resubmission');
        $this->get('/?curriculum='.$saved.'&scope=all')->assertOk()
            ->assertSee('Approve curriculum')->assertSee('Return for corrections');
        $this->from('/?curriculum='.$saved.'&scope=all')->post($url, ['action' => 'return', 'remarks' => ''])
            ->assertRedirect('/?curriculum='.$saved.'&scope=all')->assertSessionHasErrors('remarks');
        $this->get('/?curriculum='.$saved.'&scope=all')->assertOk()
            ->assertSee('Enter remarks explaining the corrections needed before returning this curriculum.');
        $this->assertSame('submitted', CurriculumPublication::where('record_id', $saved)->firstOrFail()->source_record['approval_status']);
        $this->actingAs($oloi)->post($url, ['action' => 'approve'])->assertRedirect();
        $this->assertSame('returned', CurriculumPublication::where('record_id', $id)->firstOrFail()->source_record['approval_status']);
        $this->assertSame('approved', CurriculumPublication::where('record_id', $saved)->firstOrFail()->source_record['approval_status']);
    }

    public function test_revision_http_preserves_history_and_rejects_stale_or_unchanged_saves(): void
    {
        $this->withCredentials();
        config(['curriculum_publication.catalog' => true]);
        $id = $this->record('revision', [
            'college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => [],
            'approval_history' => [['remarks' => 'Check these subject units.', 'at' => '2026-10-21T00:00:00Z']],
        ]);
        $publisher = app(CurriculumPublisher::class);
        $firstId = $publisher->publish($id);
        $original = CurriculumPublication::query()->where('record_id', $id)->firstOrFail();
        $page = $this->get('/curricula/'.$id.'/edit')->assertOk()->assertSee('Edit curriculum');
        $this->withCookie(config('session.cookie'), session()->getId());
        $body = [
            'draftToken' => $page->viewData('draftToken'), 'reviewed' => true,
            'title' => $original->source_record['label'], 'effectiveYear' => '2024',
            'rows' => $original->source_record['subjects'],
        ];
        $this->postJson('/curricula/'.$id.'/revisions', $body)->assertUnprocessable();
        $invalidIdentity = $body;
        $invalidIdentity['rows'][0]['code'] = 'MATH 101';
        $this->postJson('/curricula/'.$id.'/revisions', $invalidIdentity)->assertUnprocessable()->assertJsonValidationErrors('rows.0.code');
        $body['rows'][0]['title'] = 'Corrected subject title';
        $body['rows'][0]['code'] = 'TEST 102';
        $body['rows'][0]['lecture_units'] = '3';
        $body['rows'][0]['laboratory_units'] = '0';
        $response = $this->postJson('/curricula/'.$id.'/revisions', $body);
        $this->assertSame(200, $response->status(), $response->getContent());
        $saved = $response->json('data.id');
        $this->assertNotSame($id, $saved);
        $this->get('/?curriculum='.$saved.'&scope=all')->assertOk()->assertSee('Check these subject units.')->assertSee('OLOI remarks');
        $this->postJson('/curricula/'.$id.'/revisions', $body)->assertOk()->assertJsonPath('data.id', $saved);
        $new = CurriculumPublication::query()->where('record_id', $saved)->firstOrFail();
        $this->assertSame(2, $new->source_record['version']);
        $this->assertSame('TEST 102', $new->source_record['subjects'][0]['code']);
        $this->assertSame('TEST 101', $original->fresh()->source_record['subjects'][0]['code']);
        $this->assertSame($id, $new->source_record['series_id']);
        $this->assertSame($original->source_record, $original->fresh()->source_record);
        $this->assertNotSame($original->subject_ids, $new->subject_ids);
        $this->assertSame('Source  title', Subject::query()->where('curriculum_id', $firstId)->first()->description);
        $this->assertSame(0, CurriculumVersion::query()->where('curriculum_id', $new->curriculum_id)->first()->status);
        $this->assertSame(900, DB::table('tbl_class_schedule')->value('subject_code'));
        $stale = $this->get('/curricula/'.$id.'/edit')->assertOk();
        $body['draftToken'] = $stale->viewData('draftToken');
        $this->postJson('/curricula/'.$id.'/revisions', $body)->assertUnprocessable();
        $next = $this->get('/curricula/'.$saved.'/edit')->assertOk();
        $body['draftToken'] = $next->viewData('draftToken');
        $body['rows'][0]['title'] = 'Third version';
        $this->postJson('/curricula/'.$saved.'/revisions', $body)->assertOk();
        $this->assertSame(3, CurriculumPublication::query()->count());
        $catalog = app(\App\Services\Curriculum\Catalog\CatalogRepository::class)->load();
        $this->assertSame([1, 2, 3], array_column($catalog['curricula'], 'version'));
        $this->assertSame([$id], array_values(array_unique(array_column($catalog['curricula'], 'series_id'))));
        app(\App\Services\Curriculum\Revision\CurriculumRemovalService::class)->remove($saved);
        $this->assertSame(2, CurriculumPublication::query()->whereNull('removed_at')->count());
        $this->assertNull($original->fresh()->removed_at);
        app(\App\Services\Curriculum\Revision\CurriculumRemovalService::class)->remove($id, 'all');
        $this->assertSame(0, CurriculumPublication::query()->whereNull('removed_at')->count());
        $this->assertSame(3, CurriculumPublication::query()->count());
        $this->assertSame('Source  title', Subject::query()->where('curriculum_id', $firstId)->first()->description);
    }

    public function test_publication_is_inactive_idempotent_preserves_source_and_existing_schedules(): void
    {
        $id = $this->record();
        $publisher = app(CurriculumPublisher::class);
        $publisher->plan($id);
        $this->assertSame(0, Curriculum::query()->count());
        $curriculumId = $publisher->publish($id);
        $this->assertSame($curriculumId, $publisher->publish($id));
        $this->assertSame(1, Curriculum::query()->count());
        $this->assertSame(0, CurriculumVersion::query()->first()->status);
        $this->assertNull(Curriculum::query()->first()->approved_date);
        $published = CurriculumPublication::query()->first();
        $this->assertSame('-', $published->source_record['subjects'][0]['laboratory_units']);
        $this->assertSame('', $published->source_record['subjects'][0]['lecture_units']);
        $this->assertSame('Source  title', $published->curriculum->subjects->first()->description);
        $this->assertSame($published->subject_ids[0], $published->curriculum->subjects->first()->id);
        $this->assertSame(900, DB::table('tbl_class_schedule')->value('subject_code'));
        $this->assertSame('schedule-old', Subject::query()->findOrFail(900)->sched_id);
        Storage::disk('local')->assertExists('curriculum-imports/records/'.$id.'.json');
        $other = $publisher->publish($this->record('two'));
        $this->assertNotSame($curriculumId, $other);
        $this->assertSame([1, 1], CurriculumVersion::query()->pluck('version_number')->all());
    }

    public function test_missing_mapping_and_disabled_publication_do_not_write(): void
    {
        $id = $this->record();
        config(['curriculum_publication.programs' => []]);
        $this->artisan('curriculum:publish', ['record' => $id])->assertFailed();
        config(['curriculum_publication.enabled' => false]);
        $this->artisan('curriculum:publish', ['record' => $id, '--write' => true])->assertFailed();
        $this->assertSame(0, Curriculum::query()->count());
    }

    public function test_changed_published_record_is_rejected_without_overwriting_subjects(): void
    {
        $publisher = app(CurriculumPublisher::class);
        $id = $this->record();
        $publisher->publish($id);
        $this->record('one', ['label' => 'Changed']);
        try {
            $publisher->publish($id);
            $this->fail('Changed content must not silently replace published history.');
        } catch (ValidationException) {
            $this->assertSame('Reviewed curriculum', Curriculum::query()->first()->code);
            $this->assertSame(2, Subject::query()->count());
        }
    }

    public function test_failed_subject_insert_rolls_back_all_new_database_records(): void
    {
        Subject::creating(fn () => throw new \RuntimeException('Simulated write failure'));
        try {
            app(CurriculumPublisher::class)->publish($this->record());
            $this->fail('Simulated failure should propagate.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated write failure', $exception->getMessage());
            $this->assertSame(0, Curriculum::query()->count());
            $this->assertSame(0, CurriculumVersion::query()->count());
            $this->assertSame(0, CurriculumPublication::query()->count());
        } finally {
            Subject::flushEventListeners();
        }
    }

    public function test_unknown_effectivity_and_removed_records_are_not_published(): void
    {
        foreach ([['removed_at' => '2026-10-19']] as $index => $changes) {
            $this->artisan('curriculum:publish', ['record' => $this->record((string) $index, $changes), '--write' => true])->assertFailed();
        }
        $this->assertSame(0, Curriculum::query()->count());
        $this->assertSame('publication_test', (new Program())->getConnectionName());
    }

    public function test_database_catalog_survives_missing_json_and_withdrawal_retains_subjects(): void
    {
        $id = $this->record('catalog', ['effective_year' => null, 'college_id' => 'agriculture', 'review_notes' => [], 'semester_totals' => []]);
        app(CurriculumPublisher::class)->publish($id);
        config(['curriculum_publication.catalog' => true]);
        Storage::disk('local')->delete('curriculum-imports/records/'.$id.'.json');
        $catalog = app(\App\Services\Curriculum\Catalog\CatalogRepository::class)->load();
        $this->assertCount(1, $catalog['curricula']);
        $this->assertNull($catalog['curricula'][0]['effective_year']);
        app(\App\Services\Curriculum\Revision\CurriculumRemovalService::class)->remove($id);
        app(\App\Services\Curriculum\Revision\CurriculumRemovalService::class)->remove($id);
        $this->assertCount(0, app(\App\Services\Curriculum\Catalog\CatalogRepository::class)->load()['curricula']);
        $this->assertSame(2, Subject::query()->count());
        $this->assertNotNull(CurriculumPublication::query()->first()->removed_at);
    }

    public function test_browser_manual_save_publishes_before_reporting_success(): void
    {
        $this->withCredentials();
        config(['curriculum_publication.catalog' => true]);
        $page = $this->get('/curricula/create')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $fixture = $this->record('http');
        $row = json_decode(Storage::disk('local')->get('curriculum-imports/records/'.$fixture.'.json'), true)['subjects'][0];
        $row['lecture_units'] = '3';
        $row['laboratory_units'] = '0';
        $response = $this->postJson('/curricula/manual', [
            'draftToken' => $page->viewData('draftToken'), 'program' => self::PROGRAM,
            'major' => '', 'title' => 'Database save', 'effectiveYear' => '',
            'sourceReference' => '', 'rows' => [$row], 'reviewed' => true,
        ])->assertSuccessful();
        $this->assertSame(1, CurriculumPublication::query()->where('record_id', $response->json('data.id'))->count());
        $this->assertSame('Database save', Curriculum::query()->first()->code);
    }

    public function test_withdrawn_pdf_can_be_reimported_without_overwriting_archive(): void
    {
        config(['curriculum_publication.catalog' => true]);
        $store = app(\App\Services\Curriculum\Import\CurriculumImportStore::class);
        $fixture = $this->record('fixture');
        $row = json_decode(Storage::disk('local')->get('curriculum-imports/records/'.$fixture.'.json'), true)['subjects'][0];
        $row['source_page'] = 1;
        $row['lecture_units'] = '3';
        $row['laboratory_units'] = '0';
        $this->mock(\App\Services\Curriculum\Import\ProgramOfStudyExtractor::class)->shouldReceive('extract')->times(3)->andReturn([
            'pages' => [1], 'page_count' => 1, 'subjects' => [$row], 'source_rows' => [], 'review_notes' => [], 'semester_totals' => [],
        ]);
        $pdf = fn () => \Illuminate\Http\UploadedFile::fake()->createWithContent('Bachelor_of_Science_in_Agriculture.pdf', '%PDF-1.4 same-content');
        $metadata = ['program' => self::PROGRAM, 'title' => 'Repeat PDF', 'effectiveYear' => '2024'];
        $first = $store->preview($pdf(), $metadata, 'owner');
        $old = $store->save($first['token'], 'owner', $first['subjects']);
        app(CurriculumPublisher::class)->publish($old);
        $archive = Storage::disk('local')->get('curriculum-imports/records/'.$old.'.json');
        app(\App\Services\Curriculum\Revision\CurriculumRemovalService::class)->remove($old);
        $next = $store->preview($pdf(), $metadata, 'owner');
        $parallel = $store->preview($pdf(), $metadata, 'another-owner');
        $new = $store->save($next['token'], 'owner', $next['subjects']);
        $this->assertNotSame($old, $new);
        $this->assertSame($new, $store->draft($parallel['token'], 'another-owner')['id']);
        $this->assertSame($new, $store->save($next['token'], 'owner', $next['subjects']));
        app(CurriculumPublisher::class)->publish($new);
        $this->assertSame($archive, Storage::disk('local')->get('curriculum-imports/records/'.$old.'.json'));
        $this->assertSame(2, CurriculumPublication::query()->count());
        $this->assertSame(1, CurriculumPublication::query()->whereNull('removed_at')->count());
        $this->expectException(ValidationException::class);
        $store->preview($pdf(), $metadata, 'owner');
    }

    public function test_fractional_units_and_unrelated_majors_are_rejected(): void
    {
        $id = $this->record();
        $path = 'curriculum-imports/records/'.$id.'.json';
        $record = json_decode(Storage::disk('local')->get($path), true);
        $record['subjects'][0]['units'] = 2.5;
        Storage::disk('local')->put($path, json_encode($record));
        $this->artisan('curriculum:publish', ['record' => $id, '--write' => true])->assertFailed();
        $specialization = collect(app(\App\Services\Curriculum\Reference\ProgramManifest::class)->reference()['programs'])
            ->first(fn ($entry) => $entry['major_name'] !== null);
        config(['curriculum_publication.programs.'.$specialization['id'] => ['course_id' => 10, 'major_id' => 20]]);
        DB::table('tbl_major')->insert(['major_id' => 20, 'course_id' => 99]);
        $id = $this->record('specialization', ['program_id' => $specialization['id']]);
        $this->artisan('curriculum:publish', ['record' => $id, '--write' => true])->assertFailed();
        $this->assertSame(0, Curriculum::query()->count());
    }

    public function test_retained_file_without_publication_does_not_block_reimport(): void
    {
        config(['curriculum_publication.catalog' => true]);
        $fixture = $this->record('orphan-row');
        $row = json_decode(Storage::disk('local')->get('curriculum-imports/records/'.$fixture.'.json'), true)['subjects'][0];
        $row['source_page'] = 1;
        $row['lecture_units'] = '3';
        $row['laboratory_units'] = '0';
        $contents = '%PDF-1.4 orphan';
        $id = 'import-'.hash('sha256', self::PROGRAM.'|'.hash('sha256', $contents));
        $path = 'curriculum-imports/records/'.$id.'.json';
        Storage::disk('local')->put($path, '{"removed_at":null}');
        $this->mock(\App\Services\Curriculum\Import\ProgramOfStudyExtractor::class)->shouldReceive('extract')->once()->andReturn([
            'pages' => [1], 'page_count' => 1, 'subjects' => [$row], 'source_rows' => [], 'review_notes' => [], 'semester_totals' => [],
        ]);
        $store = app(\App\Services\Curriculum\Import\CurriculumImportStore::class);
        $preview = $store->preview(
            \Illuminate\Http\UploadedFile::fake()->createWithContent('Bachelor_of_Science_in_Agriculture.pdf', $contents),
            ['program' => self::PROGRAM, 'title' => 'Reimport'],
            'owner'
        );
        $new = $store->save($preview['token'], 'owner', $preview['subjects']);
        $this->assertNotSame($id, $new);
        $this->assertSame('{"removed_at":null}', Storage::disk('local')->get($path));
    }

    public function test_pdf_publication_checks_source_and_retains_original_file(): void
    {
        $manualId = $this->record();
        $record = json_decode(Storage::disk('local')->get('curriculum-imports/records/'.$manualId.'.json'), true);
        $id = 'import-'.hash('sha256', 'pdf');
        $record['id'] = $id;
        $record['subjects'][0]['source_page'] = 1;
        $pdfPath = 'curriculum-imports/sources/'.$id.'.pdf';
        $record['source'] = ['pdf_path' => $pdfPath, 'sha256' => hash('sha256', 'original-pdf'), 'pages' => [1]];
        Storage::disk('local')->put('curriculum-imports/records/'.$id.'.json', json_encode($record));
        $this->artisan('curriculum:publish', ['record' => $id, '--write' => true])->assertFailed();
        Storage::disk('local')->put($pdfPath, 'original-pdf');
        $this->artisan('curriculum:publish', ['record' => $id, '--write' => true])->assertSuccessful();
        $this->assertSame('original-pdf', Storage::disk('local')->get($pdfPath));
        $this->assertSame($record, CurriculumPublication::query()->first()->source_record);
        config(['curriculum_publication.catalog' => true]);
        $owner = 'pdf-revision-owner';
        $token = app(\App\Services\Curriculum\Import\ManualDraftIdentity::class)->create($owner);
        $rows = $record['subjects'];
        $rows[0]['title'] = 'Edited PDF subject';
        $rows[0]['lecture_units'] = '3';
        $rows[0]['laboratory_units'] = '0';
        $rows[] = [...$rows[0], 'code' => 'NEW 102', 'source_page' => null];
        $newId = app(\App\Services\Curriculum\Revision\CurriculumRevisionService::class)->save(
            $id,
            new \App\Data\Curriculum\ChecklistSubmission($token, $owner, $rows, ['title' => $record['label'], 'effectiveYear' => '2024'])
        );
        $revision = CurriculumPublication::query()->where('record_id', $newId)->firstOrFail()->source_record;
        $this->assertSame($record['source'], $revision['source']);
        $this->assertSame(2, $revision['version']);
        $this->assertSame('3', $revision['subjects'][0]['units']);
        $this->assertNull($revision['subjects'][1]['source_page']);
        $this->assertSame('original-pdf', Storage::disk('local')->get($pdfPath));
        $this->assertSame($record, CurriculumPublication::query()->where('record_id', $id)->first()->source_record);
    }
}
