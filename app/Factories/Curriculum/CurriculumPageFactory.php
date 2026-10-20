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
        return [
            'collegeOptions' => $this->manifest->reference()['colleges'],
            'collegePrograms' => collect($this->manifest->reference()['programs'])->unique('base_program_id')
                ->map(fn ($entry) => ['id' => $entry['base_program_id'], 'name' => $entry['base_program_name'], 'college_id' => $entry['college_id']])->values()->all(),
        ];
    }
}
