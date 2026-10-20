<?php

namespace App\Factories\Curriculum;

use App\Data\Curriculum\CurriculumPageData;
use App\Services\Curriculum\Catalog\CatalogComparison;
use App\Services\Curriculum\Catalog\CatalogExplorer;
use App\Services\Curriculum\Catalog\CatalogPage;
use App\Services\Curriculum\Import\ManualDraftIdentity;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;

class CurriculumPageFactory
{
    public function approvalStatus(\App\Models\User $user): CurriculumPageData
    {
        $assigned = $user->curriculumPrograms()->pluck('program_key')->all();

        return new CurriculumPageData('curriculum.approvals', [
            'tracking' => true,
            'programs' => collect($this->manifest->reference()['programs'])->keyBy('id'),
            'colleges' => collect($this->manifest->reference()['colleges'])->keyBy('id'),
            'publications' => \App\Models\Cais\CurriculumPublication::whereNull('removed_at')
                ->whereIn('source_record->program_id', $assigned)
                ->whereIn('source_record->approval_status', ['submitted', 'approved', 'returned'])
                ->orderByDesc('updated_at')->orderByDesc('id')->paginate(20),
        ]);
    }

    public function approvals(): CurriculumPageData
    {
        return new CurriculumPageData('curriculum.approvals', [
            'programs' => collect($this->manifest->reference()['programs'])->keyBy('id'),
            'colleges' => collect($this->manifest->reference()['colleges'])->keyBy('id'),
            'publications' => \App\Models\Cais\CurriculumPublication::whereNull('removed_at')
                ->where('source_record->approval_status', 'submitted')
                ->orderBy('updated_at')->orderBy('id')->paginate(20),
        ]);
    }

    public function access(): CurriculumPageData
    {
        return new CurriculumPageData('curriculum.access', [
            'mode' => 'manual',
            'users' => \App\Models\User::with(['roles', 'curriculumPrograms'])->orderBy('name')->paginate(25),
            'roles' => array_keys(\App\Services\Curriculum\Access\CurriculumRoles::PERMISSIONS),
            'colleges' => $this->manifest->reference()['colleges'],
            'programs' => $this->manifest->reference()['programs'],
        ]);
    }

    public function workingDrafts(\App\Models\User $user): CurriculumPageData
    {
        $assigned = $user->curriculumPrograms()->pluck('program_key');
        return new CurriculumPageData('curriculum.drafts', [
            'mode' => 'manual',
            'programs' => collect($this->manifest->reference()['programs'])->keyBy('id'),
            'drafts' => \App\Models\CurriculumWorkingDraft::where('user_id', $user->id)
                ->whereIn('program_key', $assigned)->latest('updated_at')->get(),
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
        $page = new CatalogPage($query);
        if ($expectsJson && $page->errors) {
            throw ValidationException::withMessages($page->errors);
        }
        $values = $page->viewData($this->explorer, $this->comparison);
        $values['errors'] = (new ViewErrorBag())->put('default', new MessageBag($page->errors));

        return new CurriculumPageData('curriculum.explorer', $values, $page->state());
    }

    public function manual(string $owner): CurriculumPageData
    {
        return new CurriculumPageData('curriculum.manual-entry', [
            ...$this->collegeOptions(),
            ...$this->manifest->entryOptions(), 'program' => '',
            'draftToken' => $this->identity->create($owner), 'mode' => 'manual',
        ]);
    }

    public function pdf(): CurriculumPageData
    {
        return new CurriculumPageData('curriculum.import', [
            ...$this->collegeOptions(),
            ...$this->manifest->entryOptions(), 'program' => '', 'draftToken' => '', 'mode' => 'pdf',
        ]);
    }

    public function revision(string $id, string $owner): CurriculumPageData
    {
        $record = app(\App\Services\Curriculum\Revision\CurriculumRevisionService::class)->find($id)->source_record;

        return new CurriculumPageData('curriculum.manual-entry', [...$this->manual($owner)->values, 'revision' => $record]);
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
