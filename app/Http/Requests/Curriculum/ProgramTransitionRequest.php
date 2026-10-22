<?php

namespace App\Http\Requests\Curriculum;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProgramTransitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The program service checks scope, ownership, and transition permissions.
    }

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['submit', 'approve', 'return'])],
            'revision' => ['required', 'integer', 'min:1'], 'confirmed' => ['accepted'],
            'remarks' => ['nullable', 'string', 'max:2000', 'required_if:action,return'],
            'course_id' => ['nullable', 'integer', 'min:1'],
            'major_id' => ['prohibited'],
            'major_mappings' => ['sometimes', 'array', 'max:50'],
            'major_mappings.*' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
