<?php

namespace Tests\Feature;

use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Services\Curriculum\Access\Roles;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The live preview beside the Program components and Curriculum map editors (MD/24, MD/25). */
class EntryPreviewTest extends TestCase
{
    private const PEO = '11111111-1111-4111-8111-111111111111';

    private const OUTCOME = '22222222-2222-4222-8222-222222222222';

    private const LEGEND = '33333333-3333-4333-8333-333333333333';

    private const HEADING = '44444444-4444-4444-8444-444444444444';

    private const SUBHEADING = '55555555-5555-4555-8555-555555555555';

    private const SUBJECT = '66666666-6666-4666-8666-666666666666';

    private function mapPayload(): array
    {
        return [
            ...$this->componentsPayload(),
            'subjects' => [['row_key' => self::SUBJECT, 'title' => 'Introduction to Computing']],
            'curriculumMap' => [
                'number' => '3.4', 'title' => 'Curriculum map',
                'legend' => [['id' => self::LEGEND, 'code' => 'I', 'description' => 'Introduced']],
                'groups' => [
                    ['id' => self::HEADING, 'number' => 'A.', 'title' => 'General Education', 'parent_id' => null],
                    ['id' => self::SUBHEADING, 'number' => 'A.1.', 'title' => 'GE Core Courses', 'parent_id' => self::HEADING],
                ],
                'rows' => [['subject_key' => self::SUBJECT, 'group_id' => self::SUBHEADING, 'cells' => [self::OUTCOME => self::LEGEND]]],
            ],
        ];
    }

    private function map(array $payload): TestResponse
    {
        return $this->postJson('/curricula/preview/map', $payload);
    }

    private function componentsPayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'programName' => 'BS Information Technology',
            'programObjectives' => [
                'number' => '3.1', 'title' => 'Program Educational Objectives', 'introduction' => '',
                'outcome_number' => '3.2', 'outcome_introduction' => '',
                'items' => [['id' => self::PEO, 'description' => 'Extensively-trained professionals']],
                'sections' => [['id' => 'general', 'number' => '3.2.1', 'title' => 'General outcomes']],
            ],
            'programOutcomes' => ['general' => [
                ['id' => self::OUTCOME, 'code' => 'a', 'statement' => 'Communicate effectively.', 'peo_ids' => [self::PEO]],
            ]],
        ], $overrides);
    }

    private function components(array $payload): TestResponse
    {
        return $this->postJson('/curricula/preview/components', $payload);
    }

    private function assertIdsArePrefixed(string $html): void
    {
        preg_match_all('/\bid="([^"]+)"/', $html, $ids);
        foreach ($ids[1] as $id) {
            $this->assertStringStartsWith('preview-', $id);
        }
    }

    public function test_components_preview_shows_typed_values(): void
    {
        $response = $this->components($this->componentsPayload())->assertOk();
        $this->assertTrue($response->json('success'));
        $html = $response->json('data.html');
        foreach (['3.1 Program Educational Objectives', 'Extensively-trained professionals', '3.2.1 General outcomes',
            'Communicate effectively.', '&#10003;'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('class="panel', $html);
    }

    public function test_components_preview_escapes_markup(): void
    {
        $payload = $this->componentsPayload();
        $payload['programObjectives']['items'][0]['description'] = '<b>x</b>';
        $html = $this->components($payload)->assertOk()->json('data.html');
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>x</b>', $html);
    }

    public function test_components_preview_empty_states(): void
    {
        $payload = $this->componentsPayload();
        $payload['programObjectives']['items'] = [];
        $payload['programObjectives']['sections'] = [];
        $payload['programOutcomes'] = [];
        $html = $this->components($payload)->assertOk()->json('data.html');
        $this->assertStringContainsString('Your PEOs appear here as you type them.', $html);
        $this->assertStringContainsString('Your outcome sections appear here.', $html);

        $payload = $this->componentsPayload();
        $payload['programObjectives']['items'][0]['description'] = '';
        $payload['programOutcomes']['general'][0]['statement'] = '';
        $payload['programObjectives']['sections'][] = ['id' => 'specific', 'number' => '', 'title' => 'Specific outcomes'];
        $html = $this->components($payload)->assertOk()->json('data.html');
        $this->assertStringContainsString('Outcomes you add to this section appear here.', $html);
        $this->assertStringContainsString('Type this PEO&#039;s description in the form.', $html);
        $this->assertStringContainsString('Type this outcome&#039;s statement in the form.', $html);
    }

    public function test_components_preview_relationship_empty_states(): void
    {
        $payload = $this->componentsPayload();
        $payload['programObjectives']['sections'] = [];
        $payload['programOutcomes'] = [];
        $html = $this->components($payload)->assertOk()->json('data.html');
        $this->assertStringContainsString('Relationship tables appear once you add outcome sections.', $html);
    }

    public function test_components_preview_ids_are_prefixed(): void
    {
        $html = $this->components($this->componentsPayload())->assertOk()->json('data.html');
        $this->assertStringContainsString('id="', $html);
        $this->assertIdsArePrefixed($html);
    }

    public function test_components_preview_rejects_invalid_input(): void
    {
        $payload = $this->componentsPayload();
        $payload['programObjectives']['items'][0]['description'] = str_repeat('x', 4001);
        $this->components($payload)->assertStatus(422)
            ->assertJsonValidationErrors(['programObjectives.items.0.description']);
    }

    public function test_components_preview_writes_nothing(): void
    {
        $before = [CurriculumPublication::count(), CurriculumProposal::count()];
        $this->components($this->componentsPayload())->assertOk();
        $this->assertSame($before, [CurriculumPublication::count(), CurriculumProposal::count()]);
    }

    public function test_map_preview_shows_headings_subjects_and_legend(): void
    {
        $html = $this->map($this->mapPayload())->assertOk()->json('data.html');
        foreach (['3.4 Curriculum map', 'A. General Education', 'A.1. GE Core Courses', 'Introduction to Computing', 'Introduced'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertGreaterThan(strpos($html, 'A.1. GE Core Courses'), strpos($html, 'Introduction to Computing'));
    }

    public function test_map_preview_empty_states(): void
    {
        $payload = $this->mapPayload();
        $payload['curriculumMap'] = [...$payload['curriculumMap'], 'legend' => [], 'groups' => [], 'rows' => []];
        $html = $this->map($payload)->assertOk()->json('data.html');
        $this->assertStringContainsString('Headings you create in step 2 appear here.', $html);
        $this->assertStringContainsString('Legend symbols you define in step 1 appear here.', $html);

        $payload = $this->mapPayload();
        $payload['curriculumMap']['groups'] = [$payload['curriculumMap']['groups'][0]];
        $payload['curriculumMap']['rows'] = [];
        $html = $this->map($payload)->assertOk()->json('data.html');
        $this->assertStringContainsString('Subjects you add in step 3 appear under this heading.', $html);

        $payload['programObjectives']['sections'] = [];
        $payload['programOutcomes'] = [];
        $html = $this->map($payload)->assertOk()->json('data.html');
        $this->assertStringContainsString('Outcome columns come from Program components above.', $html);
    }

    public function test_map_preview_ids_are_prefixed(): void
    {
        $html = $this->map($this->mapPayload())->assertOk()->json('data.html');
        $this->assertStringContainsString('id="', $html);
        $this->assertIdsArePrefixed($html);
    }

    public function test_map_preview_accepts_long_subject_titles_like_the_checklist(): void
    {
        $payload = $this->mapPayload();
        $payload['subjects'][] = ['row_key' => '77777777-7777-4777-8777-777777777777', 'title' => str_repeat('Long title ', 90)];
        $this->map($payload)->assertOk();
        $payload['subjects'][1]['title'] = str_repeat('x', 1001);
        $this->map($payload)->assertStatus(422)->assertJsonPath('errors', fn ($errors) => str_contains(json_encode($errors), 'subject title'));
    }

    public function test_map_row_for_a_removed_subject_returns_422(): void
    {
        $payload = $this->mapPayload();
        $payload['subjects'] = [];
        $this->map($payload)->assertStatus(422)->assertJsonValidationErrors(['curriculumMap.rows.0.subject_key']);
    }

    public function test_entry_page_has_both_preview_panes(): void
    {
        $html = $this->get('/curricula/create')->assertOk()
            ->assertSee('data-live-preview="components"', false)->assertSee('data-live-preview="map"', false)
            ->assertSee(route('curricula.preview.components'), false)->assertSee(route('curricula.preview.map'), false)
            ->getContent();
        $this->assertSame(2, substr_count($html, 'Preview · how it will look'));
    }

    public function test_preview_needs_the_editor_permission(): void
    {
        foreach ([Roles::OLOI_APPROVER, Roles::OAD_ADMIN] as $role) {
            auth()->user()->syncRoles([$role]);
            $this->components($this->componentsPayload())->assertForbidden();
        }
        auth()->logout();
        $this->assertNotSame(200, $this->components($this->componentsPayload())->status());
    }
}
