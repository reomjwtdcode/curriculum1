<?php

namespace App\Http\Requests\Curriculum;

use Illuminate\Foundation\Http\FormRequest;

/** The editor's unsaved state for the live preview. Deep rules stay in ProgramOutcomes and CurriculumMap. */
class EntryPreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route group's import-curricula Gate is the HTTP authorization boundary.
        return true;
    }

    public function rules(): array
    {
        return [
            'programName' => ['nullable', 'string', 'max:255'],
            'programObjectives' => ['sometimes', 'array'],
            'programOutcomes' => ['sometimes', 'array'],
            'curriculumMap' => ['sometimes', 'array'],
            'subjects' => ['sometimes', 'array', 'max:500'],
            'subjects.*.row_key' => ['nullable', 'string', 'max:255'],
            // The checklist allows titles up to 1,000 characters (ChecklistRows); a shorter cap would pause the preview.
            'subjects.*.title' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** Readable names, so a "Preview paused" message never shows raw field paths. */
    public function attributes(): array
    {
        return [
            'programName' => 'program name', 'subjects' => 'checklist subjects',
            'subjects.*.row_key' => 'subject reference', 'subjects.*.title' => 'subject title',
        ];
    }
}
