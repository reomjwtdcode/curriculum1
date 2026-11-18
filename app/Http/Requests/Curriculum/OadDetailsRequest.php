<?php

namespace App\Http\Requests\Curriculum;

use Illuminate\Foundation\Http\FormRequest;

class OadDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('curricula.manage-oad-details') ?? false;
    }

    public function rules(): array
    {
        return [
            // A resolution number, optionally followed by its year: 43 or 43-2024.
            'bor_resolution' => ['nullable', 'string', 'max:100', 'regex:/^\d+(-\d{4})?$/'],
            'form_code' => ['nullable', 'string', 'max:191'],
        ];
    }

    public function messages(): array
    {
        return [
            'bor_resolution.regex' => 'Use numbers only, like 43 or 43-2024.',
        ];
    }

    protected function prepareForValidation(): void
    {
        // Whitespace-only input (including tabs) saves as empty, so the status stays pending.
        foreach (['bor_resolution', 'form_code'] as $field) {
            $value = $this->input($field);
            if (is_string($value) && trim($value) === '') {
                $this->merge([$field => null]);
            }
        }
    }

    public function borResolution(): ?string
    {
        return $this->validated('bor_resolution');
    }

    public function formCode(): ?string
    {
        return $this->validated('form_code');
    }
}
