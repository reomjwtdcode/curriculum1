<?php

namespace App\Http\Requests\Curriculum;

use App\Data\Curriculum\ChecklistSubmission;
use App\Data\Curriculum\PdfExtraction;
use App\Services\Curriculum\Approval\SemesterComments;
use App\Services\Curriculum\Import\ImportStore;
use App\Services\Curriculum\Reference\ProgramManifest;
use App\Services\Curriculum\Validation\CurriculumMap;
use App\Services\Curriculum\Validation\ProgramOutcomes;
use Illuminate\Foundation\Http\FormRequest;

class EntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route group's import-curricula Gate is the HTTP authorization boundary.
        return true;
    }

    public function rules(): array
    {
        $store = app(ImportStore::class);
        $manual = $this->routeIs('curricula.manual.store');

        return [
            ...($manual ? app(ProgramOutcomes::class)->rules() : []),
            ...($manual ? app(CurriculumMap::class)->rules() : []),
            ...($manual ? app(SemesterComments::class)->rules() : []),
            ...($manual ? $store->manualMetadataRules() : $store->metadataRules()),
            ...app(ProgramManifest::class)->selectionRules($this->input('program')),
            ...($manual ? [
                'workingDraftId' => ['nullable', 'uuid'],
                'draftToken' => ['required', 'string', 'max:2000'], 'reviewed' => ['accepted'],
                'rows' => ['required', 'array', 'min:1', 'max:500'],
            ] : [
                'pdf' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.config('curriculum_imports.max_kilobytes')],
            ]),
        ];
    }

    public function metadata(): array
    {
        $metadata = $this->safe()->only(['program', 'title', 'effectiveYear', 'sourceReference', 'startPage', 'endPage']);
        // Access to the program is checked once, in the service (ImportStore::preview / ProposalStore::stage).
        $metadata['program'] = app(ProgramManifest::class)->resolveSelection($this->input('program'), $this->input('major'))['id'];

        return $metadata;
    }

    public function submission(): ChecklistSubmission
    {
        return new ChecklistSubmission(
            $this->validated('draftToken'),
            hash('sha256', $this->session()->getId()),
            $this->validated('rows'),
            $this->metadata(),
            $this->validated('programOutcomes'),
            $this->validated('programObjectives'),
            $this->validated('curriculumMap'),
            semesterNotes: $this->validated('semesterNotes'),
        );
    }

    public function extraction(): PdfExtraction
    {
        return new PdfExtraction($this->file('pdf'), $this->metadata(), hash('sha256', $this->session()->getId()));
    }

    public function attributes(): array
    {
        return [
            ...app(ProgramOutcomes::class)->attributes(),
            ...app(CurriculumMap::class)->attributes(),
            ...app(SemesterComments::class)->attributes(),
        ];
    }
}
