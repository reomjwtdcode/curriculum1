<?php

namespace App\Http\Requests\Curriculum;

use App\Data\Curriculum\ChecklistSubmission;
use App\Data\Curriculum\PdfExtraction;
use App\Services\Curriculum\Access\CurriculumAccess;
use App\Services\Curriculum\Import\CurriculumImportStore;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Foundation\Http\FormRequest;

class CurriculumEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route group's import-curricula Gate is the HTTP authorization boundary.
        return true;
    }

    public function rules(): array
    {
        $store = app(CurriculumImportStore::class);
        $manual = $this->routeIs('curricula.manual.store');

        return [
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
        $metadata['program'] = app(ProgramManifest::class)->resolveSelection($this->input('program'), $this->input('major'))['id'];
        abort_unless(app(CurriculumAccess::class)->canCreate($this->user(), $metadata['program']), 403);

        return $metadata;
    }

    public function submission(): ChecklistSubmission
    {
        return new ChecklistSubmission(
            $this->validated('draftToken'),
            hash('sha256', $this->session()->getId()),
            $this->validated('rows'),
            $this->metadata(),
        );
    }

    public function extraction(): PdfExtraction
    {
        return new PdfExtraction($this->file('pdf'), $this->metadata(), hash('sha256', $this->session()->getId()));
    }
}
