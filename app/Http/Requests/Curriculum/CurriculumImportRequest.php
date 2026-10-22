<?php

namespace App\Http\Requests\Curriculum;

use App\Data\Curriculum\ChecklistSubmission;
use App\Services\Curriculum\Access\CurriculumAccess;
use App\Services\Curriculum\Import\CurriculumImportStore;
use Illuminate\Foundation\Http\FormRequest;

class CurriculumImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route group's import-curricula Gate is the HTTP authorization boundary.
        return true;
    }

    public function rules(): array
    {
        return [
            'unfinished' => ['sometimes', 'boolean'],
            'draftToken' => ['required', 'string', 'uuid'],
            'reviewed' => $this->boolean('unfinished') ? ['nullable', 'boolean'] : ['accepted'],
            'rows' => ['present', 'array', $this->boolean('unfinished') ? 'min:0' : 'min:1', 'max:500'],
            'rows.*' => ['array'],
        ];
    }

    public function submission(): ChecklistSubmission
    {
        $draft = app(CurriculumImportStore::class)->draft(
            $this->validated('draftToken'),
            hash('sha256', $this->session()->getId())
        );
        abort_unless(app(CurriculumAccess::class)->canCreate($this->user(), $draft['metadata']['program']), 403);
        return new ChecklistSubmission(
            $this->validated('draftToken'),
            hash('sha256', $this->session()->getId()),
            $this->validated('rows'),
        );
    }
}
