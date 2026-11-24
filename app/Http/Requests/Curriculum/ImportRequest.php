<?php

namespace App\Http\Requests\Curriculum;

use App\Data\Curriculum\ChecklistSubmission;
use App\Services\Curriculum\Approval\SemesterComments;
use App\Services\Curriculum\Import\ImportStore;
use App\Services\Curriculum\Validation\CurriculumMap;
use App\Services\Curriculum\Validation\ProgramOutcomes;
use Illuminate\Foundation\Http\FormRequest;

class ImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route group's import-curricula Gate is the HTTP authorization boundary.
        return true;
    }

    public function rules(): array
    {
        return [
            ...app(ProgramOutcomes::class)->rules(),
            ...app(CurriculumMap::class)->rules(),
            ...app(SemesterComments::class)->rules(),
            'unfinished' => ['sometimes', 'boolean'],
            'draftToken' => ['required', 'string', 'uuid'],
            'reviewed' => $this->boolean('unfinished') ? ['nullable', 'boolean'] : ['accepted'],
            'rows' => ['present', 'array', $this->boolean('unfinished') ? 'min:0' : 'min:1', 'max:500'],
            'rows.*' => ['array'],
        ];
    }

    public function submission(): ChecklistSubmission
    {
        // Fails early for an expired or foreign preview. Program access is checked once, in ProposalStore::stage().
        app(ImportStore::class)->draft(
            $this->validated('draftToken'),
            hash('sha256', $this->session()->getId())
        );
        return new ChecklistSubmission(
            $this->validated('draftToken'),
            hash('sha256', $this->session()->getId()),
            $this->validated('rows'),
            programOutcomes: $this->validated('programOutcomes'),
            programObjectives: $this->validated('programObjectives'),
            curriculumMap: $this->validated('curriculumMap'),
            semesterNotes: $this->validated('semesterNotes'),
        );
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
