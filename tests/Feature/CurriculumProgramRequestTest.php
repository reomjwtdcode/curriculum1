<?php

namespace Tests\Feature;

use App\Models\Curriculum\ProgramAssignment;
use App\Models\Curriculum\RequestedProgram;
use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Reference\ProgramManifest;
use App\Services\Curriculum\Reference\ProgramMappings;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CurriculumProgramRequestTest extends TestCase
{
    private User $chair;
    private User $oloi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->chair = auth()->user();
        $this->chair->curriculumPrograms()->delete();
        ProgramAssignment::create(['user_id' => $this->chair->id, 'program_key' => 'bachelor-of-science-in-agriculture']);
        $this->oloi = User::factory()->create();
        $this->oloi->assignRole('OLOI Approver');
        config(['curriculum.connection' => 'role_fixture', 'curriculum_publication.colleges' => ['agriculture' => 1]]);
        $db = DB::connection('role_fixture');
        $db->getSchemaBuilder()->create('tbl_course', function ($table) {
            $table->increments('course_id');
            $table->integer('college_id');
            $table->string('course_name');
            $table->string('course_desc');
        });
        $db->getSchemaBuilder()->create('tbl_major', function ($table) {
            $table->increments('major_id');
            $table->integer('course_id');
            $table->string('name');
        });
        $db->table('tbl_course')->insert([
            ['course_id' => 10, 'college_id' => 1, 'course_name' => 'BSAS', 'course_desc' => 'Bachelor of Science in Agricultural Systems'],
            ['course_id' => 11, 'college_id' => 2, 'course_name' => 'BSAS', 'course_desc' => 'Bachelor of Science in Agricultural Systems'],
        ]);
        $db->table('tbl_major')->insert(['major_id' => 3, 'course_id' => 10, 'name' => 'Technology']);
    }

    private function draft(?string $major = null): RequestedProgram
    {
        $this->actingAs($this->chair)->post('/curricula/programs', [
            'college' => 'agriculture', 'name' => 'Bachelor of Science in Agricultural Systems', 'majors' => $major === null ? [] : [['name' => $major]],
        ])->assertRedirect();

        return RequestedProgram::firstOrFail();
    }

    private function decision(RequestedProgram $program, string $action, array $input = [])
    {
        return $this->postJson('/curricula/programs/'.$program->id.'/review', [
            'action' => $action, 'confirmed' => true, 'revision' => $program->fresh()->edit_count, ...$input,
        ]);
    }

    public function test_chairs_create_only_in_their_scope_and_duplicates_do_not_create_another_program(): void
    {
        $this->get('/curricula/programs/create')->assertOk()->assertSee('Majors / Tracks (optional)');
        $this->postJson('/curricula/programs', ['college' => 'science', 'name' => 'Wrong scope'])->assertForbidden();
        $this->postJson('/curricula/programs', ['college' => 'agriculture', 'name' => 'Bachelor of Science in Agriculture'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $program = $this->draft();
        $this->get('/curricula/programs')->assertOk()->assertSee($program->name);
        $this->get('/curricula/programs/'.$program->id)->assertOk()->assertSee('Submit program to OLOI');
        $this->postJson('/curricula/programs', ['college' => 'agriculture', 'name' => ' bachelor OF science in agricultural systems '])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->assertSame(1, RequestedProgram::count());
        $this->assertFalse(collect(app(ProgramManifest::class)->reference()['programs'])->contains('id', $program->programKey()));
        foreach (['OAD Admin', 'OLOI Approver'] as $role) {
            $user = User::factory()->create();
            $user->assignRole($role);
            $this->actingAs($user)->postJson('/curricula/programs', ['college' => 'agriculture', 'name' => 'Unauthorized'])->assertForbidden();
        }
    }

    public function test_confirmation_locking_saved_corrections_mapping_and_repeat_decisions_are_enforced(): void
    {
        $program = $this->draft('Technology');
        $this->decision($program, 'submit', ['confirmed' => false])->assertUnprocessable();
        $this->assertSame('draft', $program->fresh()->status);
        $this->decision($program, 'submit')->assertRedirect();
        $this->putJson('/curricula/programs/'.$program->id, [
            'college' => 'agriculture', 'name' => $program->name, 'revision' => 1,
        ])->assertForbidden();
        $this->actingAs($this->oloi)->get('/curricula/programs/'.$program->id)->assertOk()->assertSee('Approve program');
        $this->decision($program, 'return', ['remarks' => ''])->assertUnprocessable();
        $this->decision($program, 'return', ['remarks' => 'Remove the proposed major.'])->assertRedirect();
        $this->decision($program, 'return', ['remarks' => 'Duplicate'])->assertUnprocessable();
        $this->actingAs($this->chair)->get('/curricula/programs/'.$program->id)->assertOk()->assertSee('Remove the proposed major.');
        $this->decision($program, 'submit')->assertUnprocessable();
        $body = ['college' => 'agriculture', 'name' => $program->name, 'majors' => [], 'revision' => 1];
        $this->put('/curricula/programs/'.$program->id, $body)->assertRedirect();
        $this->putJson('/curricula/programs/'.$program->id, $body)->assertUnprocessable();
        $this->decision($program, 'submit')->assertRedirect();
        $this->actingAs($this->oloi);
        $this->decision($program, 'approve')->assertUnprocessable()->assertJsonValidationErrors('course_id');
        $this->decision($program, 'approve', ['course_id' => 11])->assertUnprocessable();
        $this->decision($program, 'approve', ['course_id' => 10])->assertRedirect();
        $this->decision($program, 'approve', ['course_id' => 10])->assertUnprocessable();
        $this->assertCount(4, $program->fresh()->history);
        $this->assertSame(2, DB::connection('role_fixture')->table('tbl_course')->count());
        $this->actingAs($this->chair);
        $entry = app(ProgramManifest::class)->resolveSelection($program->programKey(), null);
        $this->assertNull($entry['major_name']);
        $this->assertSame(['course_id' => 10, 'major_id' => null], app(ProgramMappings::class)->program($entry));
        $this->assertTrue(app(AccessScope::class)->canCreate($this->chair, $program->programKey()));
        $this->get('/curricula/create')->assertOk()->assertSee($program->name);
        $this->chair->curriculumPrograms()->delete();
        $this->assertFalse(app(AccessScope::class)->canCreate($this->chair, $program->programKey()));
        $this->get('/curricula/programs/'.$program->id)->assertForbidden();
    }

    public function test_optional_major_is_validated_against_the_selected_host_program(): void
    {
        $program = $this->draft('Technology');
        $this->decision($program, 'submit')->assertRedirect();
        $this->actingAs($this->oloi);
        $major = $program->majors()->firstOrFail();
        $this->decision($program, 'approve', ['course_id' => 10])->assertUnprocessable()->assertJsonValidationErrors('major_mappings.'.$major->id);
        $this->decision($program, 'approve', ['course_id' => 10, 'major_mappings' => [$major->id => 3]])->assertRedirect();
        $this->actingAs($this->chair);
        $base = app(ProgramManifest::class)->resolveSelection($program->programKey(), '');
        $specialty = app(ProgramManifest::class)->resolveSelection($program->programKey(), $major->entry_key);
        $this->assertNull(app(ProgramMappings::class)->program($base)['major_id']);
        $this->assertSame(3, app(ProgramMappings::class)->program($specialty)['major_id']);
        $program->fresh()->update(['mapping_database' => 'another-database']);
        $this->assertNull(app(ProgramMappings::class)->program($base));
    }

    public function test_specialty_assignment_does_not_grant_unrestricted_base_program_access(): void
    {
        $this->chair->curriculumPrograms()->delete();
        ProgramAssignment::create(['user_id' => $this->chair->id, 'program_key' => 'bachelor-of-science-in-biology-botany']);
        $this->assertFalse(app(AccessScope::class)->canCreate($this->chair, 'bachelor-of-science-in-biology'));
        $this->postJson('/curricula/drafts', ['program' => 'bachelor-of-science-in-biology', 'major' => '', 'rows' => []])
            ->assertForbidden();
    }

    public function test_multiple_majors_are_saved_reviewed_and_resolved_individually(): void
    {
        DB::connection('role_fixture')->table('tbl_major')->insert([
            ['major_id' => 4, 'course_id' => 10, 'name' => 'Management'],
            ['major_id' => 5, 'course_id' => 11, 'name' => 'Management'],
        ]);
        $this->post('/curricula/programs', [
            'college' => 'agriculture', 'name' => 'Bachelor of Science in Agricultural Systems',
            'majors' => [['name' => ' Technology '], ['name' => 'Management'], ['name' => '']],
        ])->assertRedirect()->assertSessionHas('curriculum-success', 'Program draft saved.');
        $program = RequestedProgram::firstOrFail();
        $this->assertSame(['Technology', 'Management'], $program->majors->pluck('name')->all());
        $this->get('/curricula/programs/'.$program->id)->assertOk()->assertSee('+ Add major')
            ->assertSee('majors[1][name]', false)->assertSee('Management')->assertSee('Program draft saved.');
        $this->decision($program, 'submit')->assertRedirect()->assertSessionHas('curriculum-success', 'Program status updated.');
        $this->actingAs($this->oloi)->get('/curricula/programs/'.$program->id)->assertOk()
            ->assertSee('CAIS major for Technology')->assertSee('CAIS major for Management');
        $first = $program->majors[0];
        $second = $program->majors[1];
        $mapping = [$first->id => 3, $second->id => 4];
        foreach ([[$first->id => 3], [$first->id => 3, $second->id => 5], [$first->id => 4, $second->id => 3]] as $invalid) {
            $this->decision($program, 'approve', ['course_id' => 10, 'major_mappings' => $invalid])->assertUnprocessable();
            $this->assertSame('submitted', $program->fresh()->status);
            $this->assertTrue($program->majors()->whereNotNull('major_id')->doesntExist());
        }
        $this->decision($program, 'approve', ['course_id' => 10, 'major_mappings' => $mapping])->assertRedirect();
        $this->actingAs($this->chair);
        $manifest = app(ProgramManifest::class);
        $options = $manifest->entryOptions($program->programKey())['majorOptions'];
        $this->assertSame(['Technology', 'Management'], array_column($options, 'name'));
        foreach ($program->majors as $major) {
            $entry = $manifest->resolveSelection($program->programKey(), $major->entry_key);
            $this->assertSame($mapping[$major->id], app(ProgramMappings::class)->program($entry)['major_id']);
        }
        $base = $manifest->resolveSelection($program->programKey(), '');
        $this->assertNull(app(ProgramMappings::class)->program($base)['major_id']);
        $this->decision($program, 'approve', ['course_id' => 10, 'major_mappings' => $mapping])->assertForbidden();
    }

    public function test_major_validation_stable_keys_and_removal_preserve_saved_data(): void
    {
        $program = $this->draft('Technology');
        $first = $program->majors()->firstOrFail();
        $url = '/curricula/programs/'.$program->id;
        $body = ['college' => 'agriculture', 'name' => $program->name, 'revision' => 1];
        foreach ([
            [['name' => 'Technology'], ['name' => ' technology ']],
            [['name' => ['wrong type']]],
            [['name' => str_repeat('x', 101)]],
        ] as $majors) {
            $this->putJson($url, [...$body, 'majors' => $majors])->assertUnprocessable();
        }
        $this->putJson($url, [...$body, 'majors' => [['id' => (string) \Illuminate\Support\Str::uuid(), 'name' => 'Forged']]])
            ->assertUnprocessable()->assertJsonValidationErrors('majors.0.id');
        $this->assertSame('Technology', $first->fresh()->name);
        $this->put($url, [...$body, 'majors' => [['id' => $first->id, 'name' => 'Technology'], ['name' => 'Management']]])->assertRedirect();
        $this->assertSame(2, $program->fresh()->edit_count);
        $this->assertSame($first->entry_key, $first->fresh()->entry_key);
        $this->put($url, [...$body, 'revision' => 2, 'majors' => []])->assertRedirect();
        $this->assertSame(0, $program->majors()->count());
        $this->assertSame(2, \App\Models\Curriculum\ProgramMajor::onlyTrashed()->count());
        $this->assertSame(3, $program->fresh()->edit_count);
    }

    public function test_program_and_major_names_require_letters_and_spaces_on_create_and_update(): void
    {
        $body = ['college' => 'agriculture', 'name' => 'Agricultural Studies'];
        foreach (['Studies 123', '123', 'Science@', 'Science-Technology', ['invalid'], 123] as $invalid) {
            $this->postJson('/curricula/programs', [...$body, 'name' => $invalid])
                ->assertUnprocessable()->assertJsonValidationErrors('name');
            $this->postJson('/curricula/programs', [...$body, 'majors' => [['name' => $invalid]]])
                ->assertUnprocessable()->assertJsonValidationErrors('majors.0.name');
        }
        $this->assertSame(0, RequestedProgram::count());
        $this->post('/curricula/programs', [...$body, 'majors' => [['name' => 'Español'], ['name' => '']]])
            ->assertRedirect()->assertSessionHasNoErrors();
        $program = RequestedProgram::firstOrFail();
        $this->assertSame('Español', $program->majors()->firstOrFail()->name);
        $this->putJson('/curricula/programs/'.$program->id, [
            ...$body, 'revision' => $program->edit_count, 'name' => 'Studies 2',
            'majors' => [['name' => 'Track!']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'majors.0.name']);
        $this->assertSame('Agricultural Studies', $program->fresh()->name);
        $this->assertSame('Español', $program->majors()->firstOrFail()->name);
    }

    public function test_shared_program_approval_exposes_one_checklist_with_specializations(): void
    {
        $this->post('/curricula/programs', [
            'college' => 'agriculture', 'name' => 'Bachelor of Science in Agricultural Systems',
            'checklist_structure' => 'shared', 'majors' => [['name' => 'Technology']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $program = RequestedProgram::firstOrFail();
        $this->assertSame('shared', $program->checklist_structure);
        $this->decision($program, 'submit')->assertRedirect();
        $this->actingAs($this->oloi)->get('/curricula/programs/'.$program->id)
            ->assertOk()->assertSee('Shared checklist with specialization choices');
        $major = $program->majors()->firstOrFail();
        $this->decision($program, 'approve', ['course_id' => 10, 'major_mappings' => [$major->id => 3]])->assertRedirect();
        $this->actingAs($this->chair);
        $manifest = app(ProgramManifest::class);
        $options = $manifest->entryOptions($program->programKey());
        $this->assertSame('shared', $options['checklistStructure']);
        $this->assertSame([], $options['majorOptions']);
        $this->assertSame(['Technology'], $options['specializationNames']);
        $this->assertCount(1, $program->fresh()->referenceEntries());
        $entry = $manifest->resolveSelection($program->programKey(), null);
        $this->assertSame(['course_id' => 10, 'major_id' => null], app(ProgramMappings::class)->program($entry));
        $this->postJson('/curricula/drafts', ['program' => $program->programKey(), 'major' => $major->entry_key, 'rows' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('major');
    }

    public function test_migration_preserves_legacy_single_major_keys_and_mapping(): void
    {
        $db = DB::connection('role_fixture');
        $db->getSchemaBuilder()->drop('curriculum_program_majors');
        $id = (string) \Illuminate\Support\Str::uuid();
        $program = RequestedProgram::create([
            'id' => $id, 'user_id' => $this->chair->id, 'college_key' => 'agriculture',
            'name' => 'Bachelor of Science in Agricultural Systems', 'major_name' => 'Technology',
            'identity_hash' => hash('sha256', $id), 'status' => 'approved', 'history' => [],
            'course_id' => 10, 'major_id' => 3, 'mapping_database' => ':memory:',
        ]);
        $default = config('database.default');
        config(['database.default' => 'role_fixture']);
        try {
            (require database_path('migrations/2026_10_21_000006_create_curriculum_program_majors.php'))->up();
        } finally {
            config(['database.default' => $default]);
        }
        $entry = app(ProgramManifest::class)->resolveSelection($program->programKey(), $program->programKey().'-major');
        $this->assertSame('Technology', $entry['major_name']);
        $this->assertSame(['course_id' => 10, 'major_id' => 3], app(ProgramMappings::class)->program($entry));
    }
}
