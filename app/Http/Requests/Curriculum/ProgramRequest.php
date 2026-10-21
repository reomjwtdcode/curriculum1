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
        foreach (['name', 'major_name'] as $field) {
            if (is_string($this->input($field))) {
                $value = preg_replace('/\s+/u', ' ', trim($this->input($field)));
                $values[$field] = $value === '' ? null : $value;
            }
        }
        $this->merge($values);
    }

    public function rules(): array
    {
        return [
            'college' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:100'],
            'major_name' => ['nullable', 'string', 'max:100'],
            'revision' => [$this->route('program') ? 'required' : 'nullable', 'integer', 'min:1'],
        ];
    }
}
