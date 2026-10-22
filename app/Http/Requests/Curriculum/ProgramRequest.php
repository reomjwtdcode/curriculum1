<?php

namespace App\Http\Requests\Curriculum;

use Illuminate\Foundation\Http\FormRequest;

class ProgramRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermissionTo('curricula.create') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $values = [];
        foreach (['name'] as $field) {
            if (is_string($this->input($field))) {
                $value = preg_replace('/\s+/u', ' ', trim($this->input($field)));
                $values[$field] = $value === '' ? null : $value;
            }
        }
        if (is_array($this->input('majors'))) {
            $values['majors'] = array_map(function ($major) {
                if (is_array($major) && is_string($major['name'] ?? null)) {
                    $major['name'] = preg_replace('/\s+/u', ' ', trim($major['name']));
                    $major['name'] = $major['name'] === '' ? null : $major['name'];
                }

                return $major;
            }, $this->input('majors'));
        }
        $this->merge($values);
    }

    public function rules(): array
    {
        return [
            'college' => ['required', 'string', 'max:100'],
            'name' => ['bail', 'required', 'string', 'max:100', 'regex:/\A\p{L}[\p{L}\p{M} ]*\z/u'],
            'checklist_structure' => ['sometimes', 'required', 'in:separate,shared'],
            'major_name' => ['prohibited'],
            'majors' => ['sometimes', 'array', 'max:50'],
            'majors.*' => ['required', 'array:id,name'],
            'majors.*.id' => ['bail', 'nullable', 'uuid', 'distinct'],
            'majors.*.name' => ['bail', 'nullable', 'string', 'max:100', 'regex:/\A\p{L}[\p{L}\p{M} ]*\z/u', 'distinct:ignore_case'],
            'revision' => [$this->route('program') ? 'required' : 'nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.regex' => 'The program name must contain letters and spaces only. Numbers and special characters are not allowed.',
            'majors.*.name.regex' => 'The major name must contain letters and spaces only. Numbers and special characters are not allowed.',
        ];
    }
}
