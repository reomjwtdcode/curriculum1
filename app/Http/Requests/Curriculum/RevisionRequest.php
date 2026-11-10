<?php

namespace App\Http\Requests\Curriculum;

use App\Data\Curriculum\ChecklistSubmission;
use App\Services\Curriculum\Validation\ProgramOutcomes;
use Illuminate\Foundation\Http\FormRequest;

class RevisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Protected by the import-curricula route Gate.
    }

    public function rules(): array
    {
        return [
            ...app(ProgramOutcomes::class)->rules(),
            'unfinished' => ['sometimes', 'boolean'],
            'expectedRevision' => ['nullable', 'integer', 'min:0'],
            'title' => [$this->boolean('unfinished') ? 'nullable' : 'required', 'string', 'max:180'],
            'effectiveYear' => ['nullable', 'string', 'max:32'],
            'draftToken' => ['required', 'string', 'max:2000'],
            'reviewed' => $this->boolean('unfinished') ? ['nullable', 'boolean'] : ['accepted'],
            'rows' => ['present', 'array', $this->boolean('unfinished') ? 'min:0' : 'min:1', 'max:500'],
            'rows.*' => ['array'],
        ];
    }

    public function submission(): ChecklistSubmission
    {
        return new ChecklistSubmission(
            $this->validated('draftToken'),
            hash('sha256', $this->session()->getId()),
            $this->validated('rows'),
            ['title' => $this->validated('title'), 'effectiveYear' => $this->validated('effectiveYear')],
            $this->validated('programOutcomes'),
            $this->validated('programObjectives'),
        );
    }

    public function attributes(): array
    {
        return app(ProgramOutcomes::class)->attributes();
    }
}
