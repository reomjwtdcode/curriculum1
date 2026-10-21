<?php

namespace App\Factories\Curriculum;

use App\Data\Curriculum\CurriculumPageData;
use App\Services\Curriculum\Catalog\CatalogComparison;
use App\Services\Curriculum\Catalog\CatalogExplorer;
use App\Data\Curriculum\CatalogPageQuery;
use App\Services\Curriculum\Import\ManualDraftIdentity;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;

class CurriculumPageFactory
{
    public function approvalStatus(\App\Models\User $user, array $query = []): CurriculumPageData
    {
        return new CurriculumPageData('curriculum.approval.index', [
            'tracking' => true,
            'programs' => collect($this->manifest->reference()['programs'])->keyBy('id'),
            'colleges' => collect($this->manifest->reference()['colleges'])->keyBy('id'),
            ...app(\App\Services\Curriculum\Approval\CurriculumApprovalListService::class)->listing($user, $query, ''),
        ]);
    }

    public function approvals(\App\Models\User $user, array $query = []): CurriculumPageData
    {
        return new CurriculumPageData('curriculum.approval.index', [
            'programs' => collect($this->manifest->reference()['programs'])->keyBy('id'),
            'colleges' => collect($this->manifest->reference()['colleges'])->keyBy('id'),
            ...app(\App\Services\Curriculum\Approval\CurriculumApprovalListService::class)->listing($user, $query, 'submitted'),
        ]);
    }

    public function access(): CurriculumPageData
    {
        return new CurriculumPageData('curriculum.access.index', [
            'mode' => 'manual',
            'users' => \App\Models\User::with(['roles', 'curriculumPrograms'])->orderBy('name')->paginate(25),
            'roles' => array_keys(\App\Services\Curriculum\Access\CurriculumRoles::PERMISSIONS),
            'colleges' => $this->manifest->reference()['colleges'],
            'programs' => $this->manifest->reference()['programs'],
        ]);
    }

    public function workingDrafts(\App\Models\User $user): CurriculumPageData
    {
        $assigned = collect($this->manifest->reference()['programs'])
            ->filter(fn ($program) => app(\App\Services\Curriculum\Access\CurriculumAccess::class)->assigned($user, $program['id']))->pluck('id');
        return new CurriculumPageData('curriculum.drafts.index', [
            'mode' => 'manual',
            'programs' => collect($this->manifest->reference()['programs'])->keyBy('id'),
            'drafts' => \App\Models\CurriculumWorkingDraft::where('user_id', $user->id)
                ->whereIn('program_key', $assigned)->latest('updated_at')->get(),
            'proposals' => \App\Models\Cais\CurriculumProposal::open()->latest('updated_at')->get()
                ->filter(fn ($proposal) => app(\App\Services\Curriculum\Access\CurriculumAccess::class)->canEdit($user, $proposal->source_record)),
        ]);
    }

    public function __construct(
        private readonly ProgramManifest $manifest,
        private readonly ManualDraftIdentity $identity,
        private readonly CatalogExplorer $explorer,
        private readonly CatalogComparison $comparison,
    ) {
    }

    public function catalog(array $query, bool $expectsJson): CurriculumPageData
    {
        $page = new CatalogPageQuery($query);
        if ($expectsJson && $page->errors) {
            throw ValidationException::withMessages($page->errors);
        }
        $values = $page->viewData($this->explorer, $this->comparison);
        $errors = request()->hasSession() ? request()->session()->get('errors', new ViewErrorBag()) : new ViewErrorBag();
        $messages = new MessageBag($errors->getBag('default')->getMessages());
        $messages->merge($page->errors);
        $values['errors'] = (clone $errors)->put('default', $messages);

        return new CurriculumPageData('curriculum.catalog.index', $values, $page->state());
    }

    public function manual(string $owner): CurriculumPageData
    {
        return new CurriculumPageData('curriculum.entry.manual', [
            ...$this->collegeOptions(),
            ...$this->manifest->entryOptions(), 'program' => '',
            'draftToken' => $this->identity->create($owner), 'mode' => 'manual',
        ]);
    }

    public function pdf(): CurriculumPageData
    {
        return new CurriculumPageData('curriculum.entry.import', [
            ...$this->collegeOptions(),
            ...$this->manifest->entryOptions(), 'program' => '', 'draftToken' => '', 'mode' => 'pdf',
        ]);
    }

    public function revision(string $id, string $owner): CurriculumPageData
    {
        $record = app(\App\Services\Curriculum\Revision\CurriculumRevisionService::class)->find($id)->source_record;
        $record['subjects'] = app(\App\Services\Curriculum\Validation\CourseIdentity::class)->editorRows($id, $record['subjects']);
        foreach ($record['subjects'] as &$row) {
            if (in_array($row['row_key'] ?? '', $record['unassigned_identity_keys'] ?? [], true)) {
                $row['origin_token'] = null;
            }
        }
        unset($row);

        return new CurriculumPageData('curriculum.entry.manual', [...$this->manual($owner)->values, 'revision' => $record]);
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
