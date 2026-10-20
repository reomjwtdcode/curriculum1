<?php

namespace App\Http\Requests\Curriculum;

use App\Data\Curriculum\ChecklistSubmission;
use Illuminate\Foundation\Http\FormRequest;

class CurriculumRevisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Protected by the import-curricula route Gate.
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:180'],
            'effectiveYear' => ['nullable', 'string', 'max:32'],
            'draftToken' => ['required', 'string', 'max:2000'],
            'reviewed' => ['accepted'], 'rows' => ['required', 'array', 'min:1', 'max:500'],
        ];
    }

    public function submission(): ChecklistSubmission
    {
        return new ChecklistSubmission(
            $this->validated('draftToken'),
            hash('sha256', $this->session()->getId()),
            $this->validated('rows'),
            ['title' => $this->validated('title'), 'effectiveYear' => $this->validated('effectiveYear')]
        );
    }
}
