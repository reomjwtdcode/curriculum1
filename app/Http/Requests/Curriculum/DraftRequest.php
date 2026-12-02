<?php

namespace App\Http\Requests\Curriculum;

use App\Data\Curriculum\WorkingDraftSubmission;
use App\Services\Curriculum\Approval\SemesterComments;
use App\Services\Curriculum\Reference\ProgramManifest;
use App\Services\Curriculum\Validation\CurriculumMap;
use App\Services\Curriculum\Validation\EffectiveYear;
use App\Services\Curriculum\Validation\ProgramOutcomes;
use Illuminate\Foundation\Http\FormRequest;

class DraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Route permission plus service program/owner checks.
    }

    public function rules(): array
    {
        return [
            ...app(ProgramOutcomes::class)->rules(),
            ...app(CurriculumMap::class)->rules(),
            ...app(SemesterComments::class)->rules(),
            ...app(ProgramManifest::class)->selectionRules($this->input('program')),
            'id' => ['nullable', 'uuid'], 'title' => ['nullable', 'string', 'max:180'],
            'effectiveYear' => app(EffectiveYear::class)->rules(),
            'sourceReference' => ['nullable', 'string', 'max:255'],
            'rows' => ['present', 'array', 'max:500'],
            'rows.*' => ['array'], 'rows.*.*' => ['nullable'],
        ];
    }

    public function submission(): WorkingDraftSubmission
    {
        return new WorkingDraftSubmission($this->validated());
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
