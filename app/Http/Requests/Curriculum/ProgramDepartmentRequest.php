<?php

namespace App\Http\Requests\Curriculum;

use Illuminate\Foundation\Http\FormRequest;

class ProgramDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The program service checks the permission and the college.
    }

    public function rules(): array
    {
        return [
            'department' => ['required', 'string', 'max:191'],
        ];
    }
}
