<?php

namespace Tests\Feature;

use App\Models\Cais\CurriculumPublication;
use App\Services\Curriculum\Publication\Publisher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * The version-numbering rules Publisher::checkRevision() applies just before an approved curriculum is written to
 * CAIS (cleanup Step 8 item 3). Each refusal is checked next to the closest record that is accepted, so a test fails
 * if a rule gets looser or stricter.
 */
class PublisherRevisionRulesTest extends TestCase
{
    private const PROGRAM = 'bachelor-of-science-in-agriculture';

    private const OTHER_PROGRAM = 'bachelor-of-science-in-information-technology';

    private const SOURCE = ['kind' => 'manual', 'pdf_path' => null, 'reference' => null];

    private const NEW_CURRICULUM = 'A new curriculum cannot claim an existing version series.';

    private const REVISION = 'The revision must retain its program, source and parent version.';

    private const NEWER_EXISTS = 'A newer version already exists. Open it and apply your changes there.';

    private const VERSION_CHANGED = 'The official version changed. Refresh the proposal before approving it.';

    private const NOT_LATEST = 'The proposal must be based on the latest approved curriculum and retain its source and program.';

    private string $parent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parent = $this->id('parent');
        $this->publish($this->parent, ['version' => 1]);
    }

    public function test_a_new_curriculum_cannot_claim_another_curriculums_series(): void
    {
        $id = $this->id('new');
        $this->assertAccepted($this->record($id, ['version' => 1]));
        $this->assertRefused($this->record($id, ['version' => 1, 'series_id' => $this->parent]), self::NEW_CURRICULUM);
        $this->assertRefused($this->record($id, ['version' => 1, 'revision_of' => $this->parent]), self::NEW_CURRICULUM);
    }

    /** Option A (developer, Nov 22): naming its own ID as the series claims nothing, like record() reads saved rows. */
    public function test_a_new_curriculum_may_name_its_own_id_as_its_series(): void
    {
        $id = $this->id('new');
        $this->assertAccepted($this->record($id, ['version' => 1, 'series_id' => $id]));
    }

    public function test_a_revision_must_keep_its_parents_series_program_and_source_and_take_the_next_version(): void
    {
        $id = $this->id('revision');
        $revision = ['version' => 2, 'series_id' => $this->parent, 'revision_of' => $this->parent];
        $this->assertAccepted($this->record($id, $revision));

        foreach ([
            'unknown parent' => ['revision_of' => $this->id('missing')],
            'no series' => ['series_id' => null],
            'another series' => ['series_id' => $this->id('other-series')],
            'another program' => ['program_id' => self::OTHER_PROGRAM],
            'a skipped version' => ['version' => 3],
            'a changed source' => ['source' => [...self::SOURCE, 'reference' => 'Changed source']],
        ] as $case => $change) {
            $this->assertRefused($this->record($id, array_replace($revision, $change)), self::REVISION, $case);
        }
    }

    public function test_a_revision_is_refused_when_its_series_already_has_that_version(): void
    {
        $this->publish($this->id('existing-v2'), ['version' => 2, 'series_id' => $this->parent, 'revision_of' => $this->parent]);

        $this->assertRefused(
            $this->record($this->id('revision'), ['version' => 2, 'series_id' => $this->parent, 'revision_of' => $this->parent]),
            self::NEWER_EXISTS,
        );
    }

    public function test_an_approved_proposal_must_take_the_next_official_version(): void
    {
        $id = $this->id('proposal');
        $proposal = ['approved_proposal' => true, 'version' => 2, 'series_id' => $this->parent,
            'revision_of' => $this->parent, 'base_version' => 1];
        $this->assertAccepted($this->record($id, $proposal));
        $this->assertRefused($this->record($id, [...$proposal, 'version' => 3]), self::VERSION_CHANGED);
        $this->assertRefused($this->record($id, [...$proposal, 'version' => 1]), self::VERSION_CHANGED);
    }

    public function test_an_approved_proposal_must_build_on_the_latest_version_with_its_program_and_source(): void
    {
        $id = $this->id('proposal');
        $proposal = ['approved_proposal' => true, 'version' => 2, 'series_id' => $this->parent,
            'revision_of' => $this->parent, 'base_version' => 1];

        foreach ([
            'another program' => ['program_id' => self::OTHER_PROGRAM],
            'a changed source' => ['source' => [...self::SOURCE, 'reference' => 'Changed source']],
            'an older base version' => ['base_version' => 0],
            // A series with no official version yet takes version 1, but its parent belongs to another series.
            'another series' => ['series_id' => $this->id('other-series'), 'version' => 1],
        ] as $case => $change) {
            $this->assertRefused($this->record($id, array_replace($proposal, $change)), self::NOT_LATEST, $case);
        }
    }

    private function id(string $seed): string
    {
        return 'manual-'.hash('sha256', 'revision-rules-'.$seed);
    }

    /** A record as publish() hands it to checkRevision(); a null change removes that field. */
    private function record(string $id, array $changes): array
    {
        $record = array_replace([
            'id' => $id, 'program_id' => self::PROGRAM, 'label' => 'Revision rules', 'approval_status' => 'approved',
            'effective_year' => '2024-2025', 'source' => self::SOURCE, 'subjects' => [],
        ], $changes);

        return array_filter($record, fn ($value) => $value !== null);
    }

    private function publish(string $id, array $changes): void
    {
        $courseId = $this->courseId();
        $curriculumId = DB::connection(config('curriculum.connection'))->table('tbl_curriculum')->insertGetId(['code' => $id]);
        CurriculumPublication::create([
            'record_id' => $id, 'record_hash' => str_repeat('0', 64), 'curriculum_id' => $curriculumId,
            'course_id' => $courseId, 'major_id' => null, 'subject_ids' => [],
            'source_record' => $this->record($id, $changes),
        ]);
    }

    private function courseId(): int
    {
        return (int) config('curriculum_publication.programs')[self::PROGRAM]['course_id'];
    }

    private function assertAccepted(array $record): void
    {
        app(Publisher::class)->checkRevision($record, $this->courseId());
        $this->addToAssertionCount(1);
    }

    private function assertRefused(array $record, string $message, string $case = ''): void
    {
        try {
            app(Publisher::class)->checkRevision($record, $this->courseId());
        } catch (ValidationException $exception) {
            $this->assertSame([$message], $exception->errors()['publication'] ?? null, $case);

            return;
        }
        $this->fail('Accepted, but expected: '.$message.($case !== '' ? ' ('.$case.')' : ''));
    }
}
