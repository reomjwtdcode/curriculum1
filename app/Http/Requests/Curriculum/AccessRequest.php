<?php

namespace App\Http\Requests\Curriculum;

use App\Services\Curriculum\Access\Roles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Route Gate and access manager authorize the actor.
    }

    public function rules(): array
    {
        return [
            'role' => ['required', Rule::in(array_keys(Roles::PERMISSIONS))],
            'college' => ['nullable', 'string'],
            'department' => ['nullable', 'string'],
        ];
    }
}
