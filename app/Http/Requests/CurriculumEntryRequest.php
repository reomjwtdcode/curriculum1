<?php

namespace App\Http\Requests;

use App\Services\Curriculum\CurriculumImportStore;
use App\Services\Curriculum\ProgramManifest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class CurriculumEntryRequest extends FormRequest {
    public function authorize(): bool {
        return Gate::allows('import-curricula');
    }

    public function rules(): array {
        $store = app(CurriculumImportStore::class);
        $manual = $this->routeIs('curricula.manual.store');

        return [
            ...($manual ? $store->manualMetadataRules() : $store->metadataRules()),
            ...app(ProgramManifest::class)->selectionRules($this->input('program')),
            ...($manual ? [
                'draftToken' => ['required', 'string', 'max:2000'], 'reviewed' => ['accepted'],
                'rows' => ['required', 'array', 'min:1', 'max:500'],
            ] : [
                'pdf' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.config('curriculum_imports.max_kilobytes')],
            ]),
        ];
    }

    public function metadata(): array {
        $metadata = $this->safe()->only(['program', 'title', 'effectiveYear', 'sourceReference', 'startPage', 'endPage']);
        $metadata['program'] = app(ProgramManifest::class)->resolveSelection($this->input('program'), $this->input('major'))['id'];

        return $metadata;
    }
}
