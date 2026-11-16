<?php

namespace Tests\Feature;

use App\Models\Cais\CurriculumProposal;
use App\Models\Curriculum\WorkingDraft;
use App\Models\User;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Import\ImportStore;
use App\Services\Curriculum\Import\ProgramOfStudyExtractor;
use App\Services\Curriculum\Validation\CourseIdentity;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Cleanup Step 8 item 1: each record-level access check runs once, in a service. These four requests come
 * from a chair who is not assigned the program. Each must be refused with exactly 403 and leave no proposal
 * row and no PDF behind.
 */
class CurriculumRecordAccessTest extends TestCase
{
    private const BSIT = 'bachelor-of-science-in-information-technology';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Cache::flush();
        $this->withCredentials();
    }

    public function test_manual_save_for_an_unassigned_program_is_403_and_saves_nothing(): void
    {
        $form = $this->manualForm();
        $this->unassign(auth()->user(), self::BSIT);

        $this->assertForbiddenAndNothingSaved($this->postJson('/curricula/manual', $form), proposals: 0);
    }

    public function test_pdf_extract_for_an_unassigned_program_is_403_and_stores_nothing(): void
    {
        $this->get('/curricula/import')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->unassign(auth()->user(), self::BSIT);
        $this->mock(ProgramOfStudyExtractor::class)->shouldNotReceive('extract');

        $response = $this->post('/curricula/extract', [
            'program' => self::BSIT, 'title' => 'Uploaded curriculum',
            'pdf' => UploadedFile::fake()->createWithContent('Bachelor_of_Science_in_Information_Technology.pdf', "%PDF-1.4\nexample"),
        ], ['Accept' => 'application/json']);

        $this->assertForbiddenAndNothingSaved($response, proposals: 0);
    }

    public function test_pdf_import_save_for_an_unassigned_program_is_403_and_saves_nothing(): void
    {
        $this->get('/curricula/import')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->mock(ProgramOfStudyExtractor::class)->shouldReceive('extract')->once()->andReturn([
            'pages' => [2], 'page_count' => 3, 'semester_totals' => [], 'review_notes' => [], 'source_rows' => [],
            'subjects' => [$this->row(['source_page' => 2])],
        ]);
        // The preview is made while the chair is still assigned; the assignment is removed before saving.
        $preview = app(ImportStore::class)->preview(
            UploadedFile::fake()->createWithContent('Bachelor_of_Science_in_Information_Technology.pdf', "%PDF-1.4\nexample"),
            ['program' => self::BSIT, 'title' => 'Uploaded curriculum'],
            hash('sha256', session()->getId()),
        );
        $draftFiles = Storage::disk('local')->files('curriculum-imports/drafts');
        $this->unassign(auth()->user(), self::BSIT);

        $response = $this->postJson('/curricula/imports', [
            'draftToken' => $preview['token'], 'rows' => [$this->row(['source_page' => 2])], 'reviewed' => true,
        ]);

        $this->assertForbiddenAndNothingSaved($response, proposals: 0, draftFiles: $draftFiles);
    }

    public function test_revision_save_by_an_unassigned_chair_is_403_and_saves_nothing(): void
    {
        // The default test chair (assigned to every program) owns a BSIT draft proposal.
        $id = app(ImportStore::class)->saveManual((string) Str::uuid(), 'owner', [
            'program' => self::BSIT, 'title' => 'Owned by another chair',
        ], [$this->row()]);
        $record = $this->savedRecord($id);

        // A second chair, assigned to a different program only.
        $other = User::factory()->create();
        $other->assignRole(Roles::CHAIR);
        $other->curriculumPrograms()->create(['program_key' => 'bachelor-of-science-in-agriculture']);
        $this->actingAs($other);
        $form = $this->manualForm(program: 'bachelor-of-science-in-agriculture');

        $response = $this->postJson('/curricula/'.$id.'/revisions', [
            'draftToken' => $form['draftToken'], 'title' => 'Taken over', 'effectiveYear' => '',
            'rows' => app(CourseIdentity::class)->editorRows($id, $record['subjects']),
            'expectedRevision' => $record['edit_count'], 'reviewed' => true,
        ]);

        $this->assertForbiddenAndNothingSaved($response, proposals: 1);
        $this->assertSame('Owned by another chair', $this->savedRecord($id)['label']);
    }

    public function test_working_draft_save_for_an_unassigned_program_is_403_and_saves_nothing(): void
    {
        $this->unassign(auth()->user(), self::BSIT);

        $response = $this->postJson('/curricula/drafts', [
            'program' => self::BSIT, 'major' => '', 'title' => 'Unfinished', 'rows' => [$this->row()],
        ]);

        $this->assertForbiddenAndNothingSaved($response, proposals: 0);
        $this->assertSame(0, WorkingDraft::count(), 'No working draft may be created.');
    }

    private function assertForbiddenAndNothingSaved(TestResponse $response, int $proposals, array $draftFiles = []): void
    {
        $this->assertSame(403, $response->status(), 'Expected exactly 403, got '.$response->status().': '.$response->getContent());
        $this->assertSame($proposals, CurriculumProposal::count(), 'No proposal row may be created.');
        $disk = Storage::disk('local');
        $this->assertSame([], $disk->files('curriculum-imports/sources'), 'No source PDF may be kept.');
        $this->assertSame($draftFiles, $disk->files('curriculum-imports/drafts'), 'No preview PDF may be stored.');
    }

    private function manualForm(string $program = self::BSIT): array
    {
        $response = $this->get('/curricula/create')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());

        return [
            'draftToken' => $response->viewData('draftToken'), 'program' => $program, 'major' => '',
            'title' => 'Manual curriculum', 'effectiveYear' => '', 'sourceReference' => '',
            'rows' => [$this->row()], 'reviewed' => true,
        ];
    }

    private function unassign(User $chair, string $program): void
    {
        $chair->curriculumPrograms()->where('program_key', $program)->delete();
    }

    private function row(array $overrides = []): array
    {
        return array_replace([
            'code' => 'IT 1100', 'title' => 'Original title', 'units' => '2',
            'lecture_units' => '2', 'laboratory_units' => '0', 'prerequisites' => '-',
            'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
            'elective_group' => '', 'source_page' => null,
        ], $overrides);
    }
}
