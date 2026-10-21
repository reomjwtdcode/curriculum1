<?php

namespace Tests\Feature;

use App\Services\Curriculum\Reference\LocalReferenceSeeder;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LocalReferenceSeederTest extends TestCase
{
    private string $originalStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalStorage = storage_path();
        $this->app->useStoragePath($this->originalStorage.'/framework/testing/reference-seed');
        config(['database.connections.reference_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'curriculum_reference.connection' => 'reference_test']);
        DB::purge('reference_test');
        $schema = Schema::connection('reference_test');
        $schema->create('tbl_college', function (Blueprint $t) {
            $t->integer('college_id')->primary();
            $t->string('college_name');
            $t->string('college_desc');
        });
        $schema->create('tbl_course', function (Blueprint $t) {
            $t->increments('course_id');
            $t->integer('college_id');
            $t->string('course_name');
            $t->string('course_desc');
            $t->string('course_type');
            $t->integer('course_status');
            $t->integer('course_variant')->default(0);
        });
        $schema->create('tbl_major', function (Blueprint $t) {
            $t->increments('major_id');
            $t->integer('course_id');
            $t->string('name');
            $t->integer('status')->default(1);
        });
    }

    protected function tearDown(): void
    {
        // Only the explicitly isolated test storage, never the user's import directory.
        File::deleteDirectory($this->originalStorage.'/framework/testing/reference-seed');
        $this->app->useStoragePath($this->originalStorage);
        parent::tearDown();
    }

    private function policy(): void
    {
        $types = collect(app(ProgramManifest::class)->reference()['programs'])
            ->mapWithKeys(fn ($p) => [$p['base_program_id'] => 'TEST_ONLY'])->all();
        config(['curriculum_reference.course_types' => $types, 'curriculum_reference.course_status' => 0]);
    }

    public function test_retries_preserve_ids_grouping_and_existing_values(): void
    {
        $this->policy();
        $service = app(LocalReferenceSeeder::class);
        $first = $service->run();
        $db = DB::connection('reference_test');
        $id = $first['programs']['bachelor-of-science-in-agriculture']['course_id'];
        $db->table('tbl_course')->where('course_id', $id)->update(['course_status' => 9]);
        $this->assertSame($first, $service->run());
        $this->assertSame(9, $db->table('tbl_college')->count());
        $this->assertSame(33, $db->table('tbl_course')->count());
        $this->assertCount(53, $first['programs']);
        $this->assertSame(9, $db->table('tbl_course')->where('course_id', $id)->value('course_status'));
        foreach ($first['programs'] as $mapping) {
            if ($mapping['major_id'] !== null) {
                $this->assertSame($mapping['course_id'], $db->table('tbl_major')->where('major_id', $mapping['major_id'])->value('course_id'));
            }
        }
        $this->assertSame('local-only', json_decode(File::get(storage_path('app/imports/local-reference-mappings.json')), true)['scope']);
    }

    public function test_missing_policy_does_not_insert_any_rows(): void
    {
        config(['curriculum_reference.course_status' => null, 'curriculum_reference.local_type_placeholder' => null]);
        try {
            app(LocalReferenceSeeder::class)->run();
            $this->fail('Required policy must be explicit.');
        } catch (ValidationException) {
            $this->assertSame(0, DB::connection('reference_test')->table('tbl_college')->count());
        }
    }

    public function test_ambiguous_existing_programs_are_not_silently_selected(): void
    {
        $this->policy();
        app(LocalReferenceSeeder::class)->run();
        $db = DB::connection('reference_test');
        $row = (array) $db->table('tbl_course')->first();
        unset($row['course_id']);
        $db->table('tbl_course')->insert($row);
        $this->expectException(ValidationException::class);
        app(LocalReferenceSeeder::class)->run();
    }
}
