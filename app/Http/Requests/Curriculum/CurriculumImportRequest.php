<?php

namespace App\Http\Requests\Curriculum;

use App\Data\Curriculum\ChecklistSubmission;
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
            'draftToken' => ['required', 'string', 'uuid'], 'reviewed' => ['accepted'],
            'rows' => ['required', 'array', 'min:1', 'max:500'],
        ];
    }

    public function submission(): ChecklistSubmission
    {
        return new ChecklistSubmission(
            $this->validated('draftToken'),
            hash('sha256', $this->session()->getId()),
            $this->validated('rows'),
        );
    }
}
