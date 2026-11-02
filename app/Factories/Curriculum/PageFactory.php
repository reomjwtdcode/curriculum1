<?php

namespace App\Factories\Curriculum;

use App\Data\Curriculum\PageData;
use App\Models\Cais\CurriculumProposal;
use App\Models\Curriculum\WorkingDraft;
use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Approval\ApprovalListService;
use App\Services\Curriculum\Import\ManualDraftIdentity;
use App\Services\Curriculum\Reference\ProgramManifest;
use App\Services\Curriculum\Revision\RevisionService;
use App\Services\Curriculum\Validation\CourseIdentity;

class PageFactory
{
    public function __construct(
        private readonly ProgramManifest $manifest,
        private readonly ManualDraftIdentity $identity,
        private readonly CatalogPageFactory $catalogPages,
        private readonly AccessScope $accessRules,
        private readonly ApprovalListService $approvalLists,
    ) {
    }

    public function approvalStatus(User $user, array $query = []): PageData
    {
        return new PageData('curriculum.chair.approval-status.index', [
            'tracking' => true,
            'programs' => collect($this->manifest->reference()['programs'])->keyBy('id'),
            'colleges' => collect($this->manifest->reference()['colleges'])->keyBy('id'),
            ...$this->approvalLists->listing($user, $query, ''),
        ]);
    }

    public function approvals(User $user, array $query = []): PageData
    {
        return new PageData('curriculum.oloi.approval.index', [
            'programs' => collect($this->manifest->reference()['programs'])->keyBy('id'),
            'colleges' => collect($this->manifest->reference()['colleges'])->keyBy('id'),
            ...$this->approvalLists->listing($user, $query, 'submitted'),
        ]);
    }

    public function access(): PageData
    {
        return new PageData('curriculum.admin.access.index', [
            'mode' => 'manual',
            'users' => User::with(['roles', 'curriculumPrograms'])->orderBy('name')->paginate(25),
            'roles' => array_keys(Roles::PERMISSIONS),
            'colleges' => $this->manifest->reference()['colleges'],
            'departments' => $this->manifest->reference()['departments'],
            'programs' => $this->manifest->reference()['programs'],
        ]);
    }

    public function workingDrafts(User $user): PageData
    {
        $assigned = collect($this->manifest->reference()['programs'])
            ->filter(fn ($program) => $this->accessRules->assigned($user, $program['id']))->pluck('id');
        return new PageData('curriculum.shared.drafts.index', [
            'mode' => 'manual',
            'programs' => collect($this->manifest->reference()['programs'])->keyBy('id'),
            'drafts' => WorkingDraft::ownedBy($user)
                ->whereIn('program_key', $assigned)->latest('updated_at')->get(),
            'proposals' => CurriculumProposal::open()->latest('updated_at')->get()
                ->filter(fn ($proposal) => $this->accessRules->canEdit($user, $proposal->source_record)),
        ]);
    }

    public function catalog(array $query, bool $expectsJson): PageData
    {
        return $this->catalogPages->make($query, $expectsJson);
    }

    public function manual(string $owner): PageData
    {
        return new PageData('curriculum.shared.entry.manual', [
            ...$this->collegeOptions(),
            ...$this->manifest->entryOptions(), 'program' => '',
            'draftToken' => $this->identity->create($owner), 'mode' => 'manual',
        ]);
    }

    public function pdf(): PageData
    {
        return new PageData('curriculum.chair.entry.import', [
            ...$this->collegeOptions(),
            ...$this->manifest->entryOptions(), 'program' => '', 'draftToken' => '', 'mode' => 'pdf',
        ]);
    }

    public function revision(string $id, string $owner): PageData
    {
        $record = app(RevisionService::class)->find($id)->source_record;
        $record['subjects'] = app(CourseIdentity::class)->editorRows($id, $record['subjects']);
        foreach ($record['subjects'] as &$row) {
            if (in_array($row['row_key'] ?? '', $record['unassigned_identity_keys'] ?? [], true)) {
                $row['origin_token'] = null;
            }
        }
        unset($row);

        return new PageData('curriculum.shared.entry.manual', [...$this->manual($owner)->values, 'revision' => $record]);
    }

    private function collegeOptions(): array
    {
        $basePrograms = array_column($this->manifest->entryOptions()['programOptions'], 'id');
        $programs = collect($this->manifest->reference()['programs'])
            ->filter(fn ($entry) => in_array($entry['base_program_id'], $basePrograms, true))->unique('base_program_id');
        $collegeIds = $programs->pluck('college_id')->all();
        return [
            'collegeOptions' => array_values(array_filter($this->manifest->reference()['colleges'], fn ($college) => in_array($college['id'], $collegeIds, true))),
            'collegePrograms' => $programs
                ->map(fn ($entry) => ['id' => $entry['base_program_id'], 'name' => $entry['base_program_name'], 'college_id' => $entry['college_id']])->values()->all(),
        ];
    }
}
