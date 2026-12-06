<?php

namespace App\Factories\Curriculum;

use App\Data\Curriculum\PageData;
use App\Models\Cais\CurriculumProposal;
use App\Models\Curriculum\WorkingDraft;
use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Approval\ApprovalListService;
use App\Services\Curriculum\Approval\ApprovalStatus;
use App\Services\Curriculum\Approval\SemesterComments;
use App\Services\Curriculum\Catalog\UndecidedMajors;
use App\Services\Curriculum\Import\ManualDraftIdentity;
use App\Services\Curriculum\Reference\ProgramManifest;
use App\Services\Curriculum\Revision\RevisionService;
use App\Services\Curriculum\Validation\CourseIdentity;
use App\Services\Curriculum\Validation\EffectiveYear;

class PageFactory
{
    public function __construct(
        private readonly ProgramManifest $manifest,
        private readonly ManualDraftIdentity $identity,
        private readonly CatalogPageFactory $catalogPages,
        private readonly AccessScope $accessRules,
        private readonly ApprovalListService $approvalLists,
        private readonly RevisionService $revisions,
        private readonly CourseIdentity $courseIdentity,
        private readonly SemesterComments $semesterComments,
        private readonly EffectiveYear $effectiveYears,
        private readonly UndecidedMajors $undecidedMajors,
    ) {
    }

    /** The Chair's page that tracks their curricula through review. */
    public function approvalStatus(User $user, array $query = []): PageData
    {
        return new PageData('curriculum.chair.approval-status.index', [
            'tracking' => true,
            'programs' => collect($this->manifest->reference()['programs'])->keyBy('id'),
            'colleges' => collect($this->manifest->reference()['colleges'])->keyBy('id'),
            ...$this->approvalLists->listing($user, $query, ''),
        ]);
    }

    /** The OLOI Approver's review queue page (the Super Admin sees it too). */
    public function approvals(User $user, array $query = []): PageData
    {
        return new PageData('curriculum.oloi.approval.index', [
            'programs' => collect($this->manifest->reference()['programs'])->keyBy('id'),
            'colleges' => collect($this->manifest->reference()['colleges'])->keyBy('id'),
            ...$this->approvalLists->listing($user, $query, ApprovalStatus::SUBMITTED),
        ]);
    }

    /** The Super Admin's page for roles and department assignments. */
    public function access(): PageData
    {
        $reference = $this->manifest->reference();

        return new PageData('curriculum.super-admin.access.index', [
            'mode' => 'manual',
            'users' => User::with(['roles', 'curriculumPrograms'])->orderBy('name')->paginate(25),
            // Role => one-line description (role guide, help line under the role field).
            'roles' => Roles::DESCRIPTIONS,
            'colleges' => $reference['colleges'],
            'departments' => $reference['departments'],
            'programs' => $reference['programs'],
            // Add user, Reset password and Deactivate appear only with the module's own login (MD/32).
            'ownLogin' => (bool) config('curriculum_access.own_login'),
        ]);
    }

    /** The Super Admin's "Students without a major" page (UndecidedMajors). */
    public function undecidedMajors(): PageData
    {
        return new PageData('curriculum.super-admin.undecided-majors.index', [
            'programs' => $this->undecidedMajors->programs(),
        ]);
    }

    /** The page listing the user's unfinished drafts. */
    public function workingDrafts(User $user): PageData
    {
        $programs = collect($this->manifest->reference()['programs']);
        // Same rule as assigned(), answered once for the whole list.
        $assignedProgramIds = $this->accessRules->programKeys($user);
        $drafts = WorkingDraft::ownedBy($user)
            ->whereIn('program_key', $assignedProgramIds)
            ->latest('updated_at')
            ->get();
        $proposals = CurriculumProposal::open()
            ->latest('updated_at')
            ->get()
            ->filter(fn ($proposal) => $this->accessRules->canEdit($user, $proposal->record()));

        return new PageData('curriculum.shared.drafts.index', [
            'mode' => 'manual',
            'programs' => $programs->keyBy('id'),
            'drafts' => $drafts,
            'proposals' => $proposals,
        ]);
    }

    /** The catalog page (built by CatalogPageFactory). */
    public function catalog(array $query, bool $expectsJson): PageData
    {
        return $this->catalogPages->make($query, $expectsJson);
    }

    /** The empty manual-entry editor for a new curriculum. */
    public function manual(string $owner): PageData
    {
        return new PageData('curriculum.shared.entry.manual', [
            ...$this->collegeOptions(),
            ...$this->manifest->entryOptions(),
            'program' => '',
            'effectiveYearOptions' => $this->effectiveYears->options(),
            'draftToken' => $this->identity->create($owner),
            'mode' => 'manual',
        ]);
    }

    /** The PDF import page. */
    public function pdf(): PageData
    {
        return new PageData('curriculum.chair.entry.import', [
            ...$this->collegeOptions(),
            ...$this->manifest->entryOptions(),
            'program' => '',
            'effectiveYearOptions' => $this->effectiveYears->options(),
            'draftToken' => '',
            'mode' => 'pdf',
        ]);
    }

    /** The editor filled with an existing curriculum, for saving a proposal (the next version). */
    public function revision(string $id, string $owner): PageData
    {
        $record = $this->revisions->find($id)->record();
        $record['subjects'] = $this->courseIdentity->editorRows($id, $record['subjects']);
        foreach ($record['subjects'] as $index => $row) {
            if (in_array($row['row_key'] ?? '', $record['unassigned_identity_keys'] ?? [], true)) {
                $record['subjects'][$index]['origin_token'] = null;
            }
        }
        // The semester notes the editor starts with (none for a revision of an approved curriculum).
        $record['semester_notes'] = $this->semesterComments->forEditing($record);

        return new PageData('curriculum.shared.entry.manual', [
            ...$this->manual($owner)->values,
            'revision' => $record,
            // Subjects already in an approved version keep their prefix; the save checks the same list.
            'lockedPrefixes' => $this->revisions->prefixLockedIndexes($record),
        ]);
    }

    private function collegeOptions(): array
    {
        $reference = $this->manifest->reference();
        $availableProgramIds = array_column($this->manifest->entryOptions()['programOptions'], 'id');
        $programs = collect($reference['programs'])
            ->filter(fn ($entry) => in_array($entry['base_program_id'], $availableProgramIds, true))
            ->unique('base_program_id');
        $collegeIds = $programs->pluck('college_id')->all();

        $colleges = array_values(array_filter(
            $reference['colleges'],
            fn ($college) => in_array($college['id'], $collegeIds, true),
        ));
        $collegePrograms = $programs->map(fn ($entry) => [
            'id' => $entry['base_program_id'],
            'name' => $entry['base_program_name'],
            'college_id' => $entry['college_id'],
        ])->values()->all();

        return [
            'collegeOptions' => $colleges,
            // All of the chair's programs in one college (always so for a department chair): the editors use it
            // without asking, and go straight to Program.
            'fixedCollege' => count($colleges) === 1 ? $colleges[0] : null,
            'collegePrograms' => $collegePrograms,
        ];
    }
}
