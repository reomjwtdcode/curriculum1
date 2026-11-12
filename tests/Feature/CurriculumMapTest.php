<?php

namespace Tests\Feature;

use App\Models\Curriculum\WorkingDraft;
use App\Services\Curriculum\Import\ImportStore;
use App\Services\Curriculum\Validation\CurriculumMap;
use App\Services\Curriculum\Validation\ProgramOutcomes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Smalot\PdfParser\Parser;
use Tests\TestCase;

class CurriculumMapTest extends TestCase
{
    private function fixture(): array
    {
        $ids = array_map(fn ($index) => sprintf('a%07x-1111-4111-8111-%012x', $index, $index), range(1, 10));
        $subjects = [];
        foreach ([$ids[0], $ids[1]] as $index => $id) {
            $subjects[] = ['row_key' => $id, 'code' => 'TEST '.(101 + $index), 'title' => 'Shared descriptive title',
                'lecture_units' => '3', 'laboratory_units' => '0', 'units' => '3', 'year_level' => 1, 'semester' => 1,
                'entry_type' => 'Checklist course', 'elective_group' => '', 'source_page' => null,
                'prerequisites' => 'None', 'prerequisite_subjects' => [], 'prerequisite_text' => 'None'];
        }
        $objectives = ['items' => [['id' => $ids[9], 'description' => 'Lead professional teams.']],
            'sections' => [['id' => 'general', 'number' => '3.2.1', 'title' => 'General outcomes'],
                ['id' => 'specific', 'number' => '3.2.2', 'title' => 'Specific outcomes']]];
        $outcomes = ['general' => [['id' => $ids[2], 'code' => 'a', 'statement' => 'Communicate effectively.', 'peo_ids' => [$ids[9]]]],
            'specific' => [['id' => $ids[3], 'code' => 'a', 'statement' => 'Develop solutions.', 'peo_ids' => [$ids[9]]]]];
        $map = ['number' => '3.4', 'title' => 'Custom curriculum map',
            'legend' => [['id' => $ids[4], 'code' => 'P', 'description' => 'Practiced'],
                ['id' => $ids[5], 'code' => 'M', 'description' => 'Mastered']],
            'groups' => [['id' => $ids[6], 'number' => 'A.', 'title' => 'General Education', 'parent_id' => null],
                ['id' => $ids[7], 'number' => 'A.1.', 'title' => 'GE Core Courses', 'parent_id' => $ids[6]],
                ['id' => $ids[8], 'number' => 'B.', 'title' => 'Common Courses', 'parent_id' => null]],
            'rows' => [['subject_key' => $ids[0], 'group_id' => $ids[7], 'cells' => [$ids[2] => $ids[4]]],
                ['subject_key' => $ids[1], 'group_id' => $ids[8], 'cells' => [$ids[3] => $ids[5]]]]];

        return [$subjects, $outcomes, $objectives, $map];
    }

    public function test_custom_map_drafts_round_trip_without_merging_same_title_subjects_or_repeated_outcome_codes(): void
    {
        [$subjects, $outcomes, $objectives, $map] = $this->fixture();
        $id = $this->postJson('/curricula/drafts', ['program' => 'bachelor-of-science-in-agriculture', 'major' => null,
            'rows' => $subjects, 'programObjectives' => $objectives, 'programOutcomes' => $outcomes, 'curriculumMap' => $map])
            ->assertOk()->json('data.id');
        $this->assertSame($map, WorkingDraft::findOrFail($id)->payload['curriculumMap']);
        $this->get('/curricula/drafts/'.$id.'/edit')->assertOk()->assertSee('data-curriculum-map-editor', false)
            ->assertSee('Add legend symbol')->assertSee('Add heading');
        $display = app(CurriculumMap::class)->forDisplay($map, $subjects, $outcomes, $objectives);
        $this->assertCount(2, $display['column_groups'][0]['sections']);
        $this->assertCount(2, $display['column_groups'][0]['columns']);
        $this->assertSame('P', $display['groups'][1]['rows'][0]['values'][$outcomes['general'][0]['id']]);
        $this->assertSame('M', $display['groups'][2]['rows'][0]['values'][$outcomes['specific'][0]['id']]);
        $this->assertSame('Shared descriptive title', $display['groups'][1]['rows'][0]['title']);
        $this->assertSame('Shared descriptive title', $display['groups'][2]['rows'][0]['title']);
        foreach ([false, true] as $printMap) {
            $html = view('curriculum.shared.catalog.partials.curriculum-map-table', ['mapView' => $display, 'printMap' => $printMap])->render();
            $document = new \DOMDocument();
            $document->loadHTML($html);
            $xpath = new \DOMXPath($document);
            $this->assertSame(1, $xpath->query('//thead/tr')->length);
            $this->assertSame(1, $xpath->query('//thead/tr/th[@scope="col"]')->length);
            $this->assertSame(0, $xpath->query('//thead/tr/th[@rowspan]')->length);
            $this->assertSame(4, $xpath->query('//tr[@class="map-heading"]/th[@scope="col"]')->length);
            $this->assertSame(0, $xpath->query('//tr[@class="map-subheading"]/th[@scope="col"]')->length);
            $this->assertSame('3', $xpath->query('//tr[@class="map-subheading"]/th')->item(0)->getAttribute('colspan'));
        }
    }

    public function test_map_labels_follow_subject_outcome_and_legend_edits_using_their_original_references(): void
    {
        [$subjects, $outcomes, $objectives, $map] = $this->fixture();
        $subjects[0]['title'] = 'Updated subject title';
        $outcomes['general'][0]['code'] = 'b';
        $objectives['sections'][0]['title'] = 'Renamed outcome section';
        $map['legend'][0]['code'] = 'R';
        $display = app(CurriculumMap::class)->forDisplay($map, $subjects, $outcomes, $objectives);
        $this->assertSame('Updated subject title', $display['groups'][1]['rows'][0]['title']);
        $this->assertSame('R', $display['groups'][1]['rows'][0]['values'][$outcomes['general'][0]['id']]);
        $this->assertSame('b', $display['column_groups'][0]['columns'][0]['code']);
        $this->assertSame('3.2.1 Renamed outcome section', $display['column_groups'][0]['sections'][0]['label']);
    }

    public function test_only_legend_outcomes_subjects_and_headings_from_this_curriculum_are_accepted(): void
    {
        [$subjects, $outcomes, $objectives, $map] = $this->fixture();
        $invalid = [];
        $copy = $map;
        $copy['rows'][0]['cells'][$outcomes['general'][0]['id']] = 'I';
        $invalid[] = $copy;
        $copy = $map;
        $copy['rows'][0]['cells'][$outcomes['general'][0]['id']] = (string) Str::uuid();
        $invalid[] = $copy;
        $copy = $map;
        $copy['rows'][0]['cells'] = [(string) Str::uuid() => $map['legend'][0]['id']];
        $invalid[] = $copy;
        $copy = $map;
        $copy['rows'][0]['subject_key'] = (string) Str::uuid();
        $invalid[] = $copy;
        $copy = $map;
        $copy['rows'][0]['group_id'] = (string) Str::uuid();
        $invalid[] = $copy;
        $copy = $map;
        $copy['groups'][0]['parent_id'] = $copy['groups'][1]['id'];
        $invalid[] = $copy;
        $copy = $map;
        $copy['legend'][1]['code'] = 'p';
        $invalid[] = $copy;
        $copy = $map;
        $copy['rows'][] = $copy['rows'][0];
        $invalid[] = $copy;
        $copy = $map;
        $copy['rows'][0]['cells'][strtoupper($outcomes['general'][0]['id'])] = $map['legend'][1]['id'];
        $invalid[] = $copy;
        foreach ($invalid as $value) {
            $this->postJson('/curricula/drafts', ['program' => 'bachelor-of-science-in-agriculture', 'major' => null,
                'rows' => $subjects, 'programObjectives' => $objectives, 'programOutcomes' => $outcomes, 'curriculumMap' => $value])
                ->assertUnprocessable();
        }
        $this->assertSame(0, WorkingDraft::count());
    }

    public function test_incomplete_map_definitions_can_be_saved_but_submission_needs_definitions_and_assigned_subjects(): void
    {
        [$subjects, $outcomes, $objectives, $map] = $this->fixture();
        $map['title'] = '';
        $map['legend'][0]['code'] = '';
        $map['groups'][0]['title'] = '';
        $map['rows'][0]['group_id'] = null;
        $service = app(CurriculumMap::class);
        $this->assertSame($map, $service->validate($map, $subjects, $outcomes, $objectives));
        try {
            $service->validate($map, $subjects, $outcomes, $objectives, complete: true);
            $this->fail('Incomplete map definitions were accepted.');
        } catch (ValidationException $exception) {
            foreach (['title', 'legend.0.code', 'groups.0.title', 'rows.0.group_id'] as $field) {
                $this->assertArrayHasKey('curriculumMap.'.$field, $exception->errors());
            }
        }
        $this->assertSame([], $service->validate([], [], [], [], complete: true));
        $this->assertNull($service->forDisplay([], [], [], []));
    }

    public function test_blank_cells_are_allowed_and_existing_outcome_snapshots_do_not_acquire_generated_references(): void
    {
        [$subjects, $outcomes, $objectives, $map] = $this->fixture();
        foreach ($map['rows'] as &$row) {
            $row['cells'] = [];
        }
        unset($row);
        $this->assertSame($map, app(CurriculumMap::class)->validate($map, $subjects, $outcomes, $objectives, complete: true));
        $legacy = ['general' => [['code' => 'a', 'statement' => 'Communicate effectively.']]];
        $normalized = app(ProgramOutcomes::class)->validate($legacy, objectives: $objectives);
        $this->assertSame($legacy['general'], $normalized['general']);
        $outcomes['specific'][0]['id'] = $outcomes['general'][0]['id'];
        $this->expectException(ValidationException::class);
        app(ProgramOutcomes::class)->validate($outcomes, objectives: $objectives);
    }

    public function test_map_is_saved_idempotently_and_exported_between_outcomes_and_checklist(): void
    {
        Storage::fake('local');
        config(['curriculum_publication.catalog' => false]);
        [$subjects, $outcomes, $objectives, $map] = $this->fixture();
        $map['title'] = 'Curriculum map <b>literal</b>';
        $token = (string) Str::uuid();
        $store = app(ImportStore::class);
        $metadata = ['program' => 'bachelor-of-science-in-agriculture', 'title' => 'Map test curriculum'];
        $id = $store->saveManual($token, 'owner', $metadata, $subjects, $outcomes, $objectives, $map);
        $this->assertSame($id, $store->saveManual($token, 'owner', $metadata, $subjects, $outcomes, $objectives, []));
        $path = 'curriculum-imports/records/'.$id.'.json';
        $record = json_decode(Storage::disk('local')->get($path), true);
        $this->assertSame($map, $record['curriculum_map']);
        $record['approval_status'] = 'approved';
        Storage::disk('local')->put($path, json_encode($record));
        $this->get('/?curriculum='.$id)->assertOk()->assertSee('Curriculum map &lt;b&gt;literal&lt;/b&gt;', false)
            ->assertSee('GE Core Courses')->assertSee('Practiced')->assertSee('Mastered');
        $text = (new Parser())->parseContent($this->get('/curricula/'.$id.'/download')->assertOk()->getContent())->getText();
        foreach (['Curriculum map <b>literal</b>', 'A.1. GE Core Courses', 'Mastered', 'General outcomes', 'Specific outcomes'] as $word) {
            $this->assertStringContainsString($word, $text);
        }
        $this->assertLessThan(strpos($text, 'Curriculum map <b>literal</b>'), strpos($text, 'Program Outcomes and their Relationship'));
        $this->assertLessThan(strpos($text, 'Program of Study'), strpos($text, 'Curriculum map <b>literal</b>'));
        $this->assertSame(4, substr_count($text, 'Shared descriptive title'));
    }

    public function test_wide_maps_continue_outcome_sections_without_dropping_columns(): void
    {
        [$subjects, $outcomes, $objectives, $map] = $this->fixture();
        $outcomes['general'] = [];
        for ($index = 0; $index < 27; $index++) {
            $outcomes['general'][] = ['id' => (string) Str::uuid(), 'code' => (string) ($index + 1), 'statement' => 'Outcome '.$index];
        }
        $display = app(CurriculumMap::class)->forDisplay($map, $subjects, $outcomes, $objectives);
        $this->assertSame([24, 4], array_map(fn ($group) => count($group['columns']), $display['column_groups']));
        $this->assertSame('Specific outcomes', $objectives['sections'][1]['title']);
        $this->assertSame(1, $display['column_groups'][1]['sections'][1]['span']);
        $map['legend'][0]['code'] = 'PRACTICE';
        $display = app(CurriculumMap::class)->forDisplay($map, $subjects, $outcomes, $objectives);
        $this->assertSame([12, 12, 4], array_map(fn ($group) => count($group['columns']), $display['column_groups']));
    }

    public function test_pdf_review_saves_the_map_without_rewriting_original_extraction(): void
    {
        Storage::fake('local');
        config(['curriculum_publication.catalog' => false]);
        $this->withCredentials();
        $this->get('/curricula/import')->assertOk();
        [$subjects, $outcomes, $objectives, $map] = $this->fixture();
        foreach ($subjects as &$subject) {
            $subject['source_page'] = 1;
        }
        unset($subject);
        $extraction = ['pages' => [1], 'page_count' => 1, 'subjects' => $subjects,
            'source_rows' => [['raw' => 'Original extraction']], 'review_notes' => [], 'semester_totals' => []];
        $this->mock(\App\Services\Curriculum\Import\ProgramOfStudyExtractor::class)
            ->shouldReceive('extract')->once()->andReturn($extraction);
        $store = app(ImportStore::class);
        $preview = $store->preview(
            \Illuminate\Http\UploadedFile::fake()->createWithContent(
                'Bachelor_of_Science_in_Agriculture.pdf',
                '%PDF-1.4 source for map test'
            ),
            ['program' => 'bachelor-of-science-in-agriculture', 'title' => 'Imported map test'],
            hash('sha256', session()->getId())
        );
        $this->withCookie(config('session.cookie'), session()->getId());
        $id = $this->postJson('/curricula/imports', ['draftToken' => $preview['token'], 'rows' => $preview['subjects'], 'reviewed' => true,
            'programObjectives' => $objectives, 'programOutcomes' => $outcomes, 'curriculumMap' => $map])
            ->assertOk()->json('data.id');
        $record = json_decode(Storage::disk('local')->get('curriculum-imports/records/'.$id.'.json'), true);
        $this->assertSame($map, $record['curriculum_map']);
        $this->assertSame($extraction, $record['extraction']);
        $this->assertTrue(Storage::disk('local')->exists($record['source']['pdf_path']));
    }
}
