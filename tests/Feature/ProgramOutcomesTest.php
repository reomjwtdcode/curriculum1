<?php

namespace Tests\Feature;

use App\Models\Curriculum\WorkingDraft;
use App\Services\Curriculum\Import\ImportStore;
use App\Services\Curriculum\Validation\ProgramOutcomes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProgramOutcomesTest extends TestCase
{
    public function test_main_component_headings_keep_their_numbers_through_draft_save(): void
    {
        $id = $this->postJson('/curricula/drafts', [
            'program' => 'bachelor-of-science-in-agriculture', 'major' => null, 'rows' => [],
            'programObjectives' => ['number' => '3.1', 'outcome_number' => '3.2'],
        ])->assertOk()->json('data.id');
        $objectives = WorkingDraft::findOrFail($id)->payload['programObjectives'];
        $display = app(ProgramOutcomes::class)->objectivesForDisplay($objectives);
        $this->assertSame('3.1 Program Educational Objectives', $display['heading']);
        $this->assertSame('3.2 Program Outcomes', $display['outcome_heading']);
        $this->assertSame('Program Outcomes', app(ProgramOutcomes::class)->objectivesForDisplay([])['outcome_heading']);
        foreach (['3..2', ['3.2'], str_repeat('1', 33), '3.1'] as $number) {
            $this->postJson('/curricula/drafts', [
                'program' => 'bachelor-of-science-in-agriculture', 'major' => null, 'rows' => [],
                'programObjectives' => ['number' => '3.1', 'outcome_number' => $number],
            ])->assertUnprocessable()->assertJsonValidationErrors('programObjectives.outcome_number');
        }
    }

    public function test_optional_peo_section_number_is_saved_and_missing_legacy_numbers_are_not_invented(): void
    {
        $id = $this->postJson('/curricula/drafts', [
            'program' => 'bachelor-of-science-in-agriculture', 'major' => null, 'rows' => [],
            'programObjectives' => ['number' => '3.1.', 'title' => 'Graduate educational objectives'],
        ])->assertOk()->json('data.id');
        $objectives = WorkingDraft::findOrFail($id)->payload['programObjectives'];
        $this->assertSame('3.1.', $objectives['number']);
        $service = app(ProgramOutcomes::class);
        $this->assertSame('Graduate educational objectives', $objectives['title']);
        $this->assertSame('3.1. Graduate educational objectives', $service->objectivesForDisplay($objectives)['heading']);
        $this->assertSame('Program Educational Objectives', $service->objectivesForDisplay([])['heading']);
        $this->assertArrayNotHasKey('number', $service->validateObjectives([]));
        $this->get('/curricula/drafts/'.$id.'/edit')->assertOk()->assertSee('data-objective-number', false)->assertSee('data-objective-title', false);
    }

    public function test_peo_section_headings_allow_incomplete_drafts_but_require_text_before_submission(): void
    {
        $id = $this->postJson('/curricula/drafts', [
            'program' => 'bachelor-of-science-in-agriculture', 'major' => null, 'rows' => [],
            'programObjectives' => ['title' => ''],
        ])->assertOk()->json('data.id');
        $this->assertSame('', WorkingDraft::findOrFail($id)->payload['programObjectives']['title']);
        foreach ([str_repeat('a', 256), ['nested']] as $title) {
            $this->postJson('/curricula/drafts', [
                'program' => 'bachelor-of-science-in-agriculture', 'major' => null, 'rows' => [],
                'programObjectives' => ['title' => $title],
            ])->assertUnprocessable()->assertJsonValidationErrors('programObjectives.title');
        }
        try {
            app(ProgramOutcomes::class)->validate([], complete: true, objectives: ['title' => '']);
            $this->fail('A cleared section heading was accepted for submission.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('programObjectives.title', $exception->errors());
        }
    }

    public function test_peo_section_number_uses_document_number_validation_and_cannot_duplicate_an_outcome_section(): void
    {
        foreach (['3..1', '<b>3.1</b>', str_repeat('1', 33), ['3.1']] as $number) {
            $this->postJson('/curricula/drafts', [
                'program' => 'bachelor-of-science-in-agriculture', 'major' => null, 'rows' => [],
                'programObjectives' => ['number' => $number],
            ])->assertUnprocessable()->assertJsonValidationErrors('programObjectives.number');
        }
        $this->postJson('/curricula/drafts', [
            'program' => 'bachelor-of-science-in-agriculture', 'major' => null, 'rows' => [],
            'programObjectives' => ['number' => '3.1', 'sections' => [
                ['id' => 'general', 'number' => '3.1.', 'title' => 'General outcomes'],
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors('programObjectives.sections.0.number');
    }

    public function test_new_forms_start_without_fixed_sections_and_custom_sections_determine_the_required_outcomes(): void
    {
        $this->get('/curricula/create')->assertOk()->assertSee('Add outcome section')
            ->assertDontSee('Program outcomes common to ITE disciplines');
        $peoId = (string) Str::uuid();
        $sectionId = (string) Str::uuid();
        $objectives = ['items' => [['id' => $peoId, 'description' => 'Educational objective.']],
            'sections' => [['id' => $sectionId, 'number' => '3.2.1', 'title' => 'Outcomes common to design disciplines']]];
        $outcomes = [$sectionId => [['code' => 'a', 'description' => 'Table wording.',
            'statement' => 'Outcome wording.', 'peo_ids' => [$peoId]]]];
        $service = app(ProgramOutcomes::class);
        $this->assertSame($outcomes, $service->validate($outcomes, complete: true, objectives: $objectives));
        $display = $service->forDisplay($outcomes, 'Program', $objectives['sections']);
        $this->assertCount(1, $display);
        $this->assertSame('3.2.1 Outcomes common to design disciplines', $display[0]['label']);
        $id = $this->postJson('/curricula/drafts', [
            'program' => 'bachelor-of-science-in-agriculture', 'major' => null, 'rows' => [],
            'programObjectives' => $objectives, 'programOutcomes' => $outcomes,
        ])->assertOk()->json('data.id');
        $this->assertSame($objectives['sections'], WorkingDraft::findOrFail($id)->payload['programObjectives']['sections']);
        $this->assertSame($outcomes, WorkingDraft::findOrFail($id)->payload['programOutcomes']);
    }

    public function test_custom_section_drafts_can_be_incomplete_but_submission_needs_a_heading_and_outcomes(): void
    {
        $sectionId = (string) Str::uuid();
        $objectives = ['sections' => [['id' => $sectionId, 'title' => '', 'number' => '']]];
        $this->postJson('/curricula/drafts', [
            'program' => 'bachelor-of-science-in-agriculture', 'major' => null, 'rows' => [],
            'programObjectives' => $objectives, 'programOutcomes' => [$sectionId => []],
        ])->assertOk();
        try {
            app(ProgramOutcomes::class)->validate([$sectionId => []], complete: true, objectives: $objectives);
            $this->fail('An incomplete section was submitted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('programObjectives.sections.0.title', $exception->errors());
            $this->assertArrayHasKey('programOutcomes.'.$sectionId, $exception->errors());
        }
        try {
            app(ProgramOutcomes::class)->validate([], complete: true, objectives: ['sections' => []]);
            $this->fail('Submission without a section was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('programObjectives.sections', $exception->errors());
        }
    }

    public function test_duplicate_malformed_and_orphaned_section_definitions_are_rejected(): void
    {
        $id = (string) Str::uuid();
        $second = (string) Str::uuid();
        foreach ([
            [['id' => $id], ['id' => $id]],
            [['id' => '../invalid']],
            [['id' => $id, 'number' => '3.2.1'], ['id' => $second, 'number' => '3.2.1.']],
            [['id' => $id, 'number' => 'section three']],
            [['id' => $id, 'title' => str_repeat('x', 256)]],
            [['id' => $id, 'host_program_id' => 100]],
        ] as $sections) {
            $this->postJson('/curricula/drafts', [
                'program' => 'bachelor-of-science-in-agriculture', 'major' => null, 'rows' => [],
                'programObjectives' => ['sections' => $sections], 'programOutcomes' => [],
            ])->assertUnprocessable();
        }
        $this->postJson('/curricula/drafts', [
            'program' => 'bachelor-of-science-in-agriculture', 'major' => null, 'rows' => [],
            'programObjectives' => ['sections' => []], 'programOutcomes' => ['all_programs' => []],
        ])->assertUnprocessable()->assertJsonValidationErrors('programOutcomes.all_programs');
        $response = $this->postJson('/curricula/drafts', [
            'program' => 'bachelor-of-science-in-agriculture', 'major' => null, 'rows' => [],
            'programObjectives' => ['sections' => [['id' => $id, 'title' => 'Section']]],
            'programOutcomes' => [$id => [['code' => '!']]],
        ])->assertUnprocessable();
        $message = $response->json('errors')['programOutcomes.'.$id.'.0.code'][0];
        $this->assertStringContainsString('outcome code', $message);
        $this->assertStringNotContainsString($id, $message);
        $this->assertSame(0, WorkingDraft::count());
    }

    public function test_legacy_table_wording_and_checked_relationships_are_preserved_in_drafts(): void
    {
        $peoId = (string) Str::uuid();
        $objectives = ['introduction' => 'Years after graduation:', 'outcome_introduction' => 'By graduation:',
            'items' => [['id' => $peoId, 'description' => 'Lead professional teams.']]];
        $outcomes = ['all_programs' => [['code' => 'c', 'description' => 'Design computing solutions.',
            'statement' => 'Work in multidisciplinary teams.', 'peo_ids' => [$peoId]]]];
        $id = $this->postJson('/curricula/drafts', [
            'program' => 'bachelor-of-science-in-agriculture', 'major' => null, 'rows' => [],
            'programObjectives' => $objectives, 'programOutcomes' => $outcomes,
        ])->assertOk()->json('data.id');
        $payload = WorkingDraft::findOrFail($id)->payload;
        $this->assertSame($objectives, $payload['programObjectives']);
        $this->assertSame($outcomes['all_programs'], $payload['programOutcomes']['all_programs']);
        $this->get('/curricula/drafts/'.$id.'/edit')->assertOk()->assertSee('Program Educational Objectives')
            ->assertSee('data-outcome-matrix', false);
    }

    public function test_foreign_deleted_duplicate_and_malformed_peo_references_are_rejected_even_in_drafts(): void
    {
        $peoId = (string) Str::uuid();
        $objectives = ['items' => [['id' => $peoId, 'description' => 'Objective']]];
        foreach ([[(string) Str::uuid()], [$peoId, $peoId], ['invalid'], [['nested']]] as $links) {
            $this->postJson('/curricula/drafts', [
                'program' => 'bachelor-of-science-in-agriculture', 'major' => null, 'rows' => [],
                'programObjectives' => $objectives,
                'programOutcomes' => ['all_programs' => [['code' => 'a', 'description' => 'Table', 'peo_ids' => $links]]],
            ])->assertUnprocessable();
        }
        foreach ([
            ['items' => [['id' => $peoId], ['id' => strtoupper($peoId)]]],
            ['items' => [['id' => 'invalid']]],
            ['items' => ['named' => ['id' => $peoId]]],
            ['items' => [['id' => $peoId, 'extra' => true]]],
        ] as $invalid) {
            $this->postJson('/curricula/drafts', [
                'program' => 'bachelor-of-science-in-agriculture', 'major' => null, 'rows' => [],
                'programObjectives' => $invalid,
            ])->assertUnprocessable();
        }
        $this->assertSame(0, WorkingDraft::count());
    }

    public function test_submission_requires_an_objective_statement_and_at_least_one_check(): void
    {
        $service = app(ProgramOutcomes::class);
        $peoId = (string) Str::uuid();
        $outcomes = array_fill_keys(array_keys(ProgramOutcomes::LEGACY_GROUPS), [[
            'code' => 'a', 'description' => 'Table text.', 'statement' => '', 'peo_ids' => [],
        ]]);
        try {
            $service->validate($outcomes, complete: true, objectives: ['items' => [['id' => $peoId, 'description' => '']]]);
            $this->fail('Incomplete components were accepted.');
        } catch (ValidationException $exception) {
            foreach (['programObjectives.items.0.description', 'programOutcomes.all_programs.0.statement', 'programOutcomes.all_programs.0.peo_ids'] as $key) {
                $this->assertArrayHasKey($key, $exception->errors());
            }
        }
    }

    public function test_incomplete_legacy_draft_round_trips_without_inventing_unrecorded_sections(): void
    {
        $outcomes = ['all_programs' => [['code' => 'a', 'description' => '']], 'program_specific' => []];
        $id = $this->postJson('/curricula/drafts', [
            'program' => 'bachelor-of-science-in-agriculture', 'major' => null, 'rows' => [],
            'programOutcomes' => $outcomes,
        ])->assertOk()->json('data.id');
        $expected = $outcomes;
        $this->assertEquals($expected, WorkingDraft::findOrFail($id)->payload['programOutcomes']);
        $page = $this->get('/curricula/drafts/'.$id.'/edit')->assertOk();
        $this->assertEquals($expected, $page->viewData('workingDraft')->payload['programOutcomes']);
        $page->assertSee('Add outcome section')->assertSee('data-outcome-editor', false);
    }

    public function test_group_membership_shapes_and_code_uniqueness_are_validated_server_side(): void
    {
        $invalid = [
            ['unknown' => []],
            ['all_programs' => 'invalid'],
            ['all_programs' => ['named' => ['code' => 'a', 'description' => 'Test']]],
            ['all_programs' => [['code' => ['nested'], 'description' => 'Test']]],
            ['all_programs' => [['code' => 'a', 'description' => ['nested']]]],
            ['all_programs' => [['code' => 'a', 'description' => 'Test', 'peo' => true]]],
            ['all_programs' => [['code' => 'a', 'description' => 'First'], ['code' => 'A', 'description' => 'Second']]],
            ['all_programs' => array_fill(0, 101, ['code' => '', 'description' => ''])],
            ['all_programs' => [['code' => 'a', 'description' => str_repeat('x', 4001)]]],
        ];
        foreach ($invalid as $outcomes) {
            $this->postJson('/curricula/drafts', [
                'program' => 'bachelor-of-science-in-agriculture', 'major' => null, 'rows' => [],
                'programOutcomes' => $outcomes,
            ])->assertUnprocessable();
        }
        $this->assertSame(0, WorkingDraft::count());
        $peoId = (string) Str::uuid();
        $complete = array_fill_keys(array_keys(ProgramOutcomes::LEGACY_GROUPS), [[
            'code' => 'a', 'description' => 'Table description.', 'statement' => 'Outcome statement.', 'peo_ids' => [$peoId],
        ]]);
        $objectives = ['items' => [['id' => $peoId, 'description' => 'An educational objective.']]];
        $this->assertSame($complete, app(ProgramOutcomes::class)->validate($complete, complete: true, objectives: $objectives));
    }

    public function test_each_recorded_section_needs_complete_outcomes_before_submission(): void
    {
        try {
            app(ProgramOutcomes::class)->validate([
                'all_programs' => [['code' => '', 'description' => 'Some text']],
                'ite_disciplines' => [['code' => 'a', 'description' => '  ']],
            ], complete: true);
            $this->fail('Incomplete outcomes were accepted.');
        } catch (ValidationException $exception) {
            foreach (['programOutcomes.all_programs.0.code', 'programOutcomes.ite_disciplines.0.statement'] as $field) {
                $this->assertArrayHasKey($field, $exception->errors());
            }
        }
    }

    public function test_statements_supply_the_matrix_wording_without_a_second_description(): void
    {
        $peoId = (string) Str::uuid();
        $objectives = ['items' => [['id' => $peoId, 'description' => 'Lead professional teams.']]];
        $outcomes = ['all_programs' => [['code' => 'c',
            'statement' => 'Work in multidisciplinary teams.', 'peo_ids' => [$peoId]]]];
        $service = app(ProgramOutcomes::class);
        $this->assertSame($outcomes, $service->validate($outcomes, complete: true, objectives: $objectives));
        $id = $this->postJson('/curricula/drafts', [
            'program' => 'bachelor-of-science-in-agriculture', 'major' => null, 'rows' => [],
            'programObjectives' => $objectives, 'programOutcomes' => $outcomes,
        ])->assertOk()->json('data.id');
        $this->assertSame($outcomes, WorkingDraft::findOrFail($id)->payload['programOutcomes']);

        // Older duplicate wording cannot override an entered statement, even a blank one.
        $outcomes['all_programs'][0]['description'] = 'Earlier table wording.';
        $row = $service->forDisplay($outcomes, 'Program')[0]['rows'][0];
        $this->assertSame($row['statement'], $row['description']);
        $this->assertSame([$peoId], $row['peo_ids']);
        $outcomes['all_programs'][0]['statement'] = '';
        $this->assertSame('', $service->forDisplay($outcomes, 'Program')[0]['rows'][0]['description']);
        unset($outcomes['all_programs'][0]['statement']);
        $this->assertSame('Earlier table wording.', $service->forDisplay($outcomes, 'Program')[0]['rows'][0]['description']);
    }

    public function test_manual_save_keeps_outcomes_and_retries_do_not_overwrite_them(): void
    {
        Storage::fake('local');
        $store = app(ImportStore::class);
        $outcomes = ['all_programs' => [['code' => 'a', 'description' => 'Original outcome.']]];
        $metadata = ['program' => 'bachelor-of-science-in-agriculture', 'title' => 'Outcomes and checklist'];
        $rows = [[
            'code' => 'AGRI 1100', 'title' => 'Agriculture', 'lecture_units' => '3', 'laboratory_units' => '0',
            'units' => '3', 'prerequisites' => '', 'year_level' => 1, 'semester' => 1,
            'entry_type' => 'Checklist course', 'elective_group' => '', 'source_page' => null,
        ]];
        $token = (string) Str::uuid();
        $id = $store->saveManual($token, 'owner', $metadata, $rows, $outcomes);
        $this->assertSame($id, $store->saveManual($token, 'owner', $metadata, $rows, []));
        $record = json_decode(Storage::disk('local')->get('curriculum-imports/records/'.$id.'.json'), true);
        $this->assertSame('Original outcome.', $record['program_outcomes']['all_programs'][0]['description']);
        $this->assertNull($record['source']['pdf_path']);
        $this->get('/?curriculum='.$id)->assertOk()->assertSee('Original outcome.')
            ->assertSee('Program outcomes common to all programs');
    }
}
