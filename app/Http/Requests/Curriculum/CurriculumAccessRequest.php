<?php

namespace App\Http\Requests\Curriculum;

use App\Services\Curriculum\Access\CurriculumRoles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CurriculumAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Route Gate and access manager authorize the actor.
    }

    public function rules(): array
    {
        return [
            'role' => ['required', Rule::in(array_keys(CurriculumRoles::PERMISSIONS))],
            'college' => ['nullable', 'string'],
            'department' => ['nullable', 'string'],
        ];
    }
}
