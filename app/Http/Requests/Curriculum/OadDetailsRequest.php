<?php

namespace App\Http\Requests\Curriculum;

use Illuminate\Foundation\Http\FormRequest;

class OadDetailsRequest extends FormRequest
{
    private const FIELDS = ['bor_resolution', 'form_code', 'ched_noted_on'];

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
            // Only the approved version's form sends it (Admin corrects OLOI's entry).
            'ched_noted_on' => [
                'sometimes', 'nullable', 'date_format:Y-m-d',
                'before_or_equal:'.now(config('curriculum.timezone'))->toDateString(),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'bor_resolution.regex' => 'Use numbers only, like 43 or 43-2024.',
            'ched_noted_on.date_format' => 'Enter a valid date.',
            'ched_noted_on.before_or_equal' => 'The CHED date cannot be in the future.',
        ];
    }

    protected function prepareForValidation(): void
    {
        // Whitespace-only input (including tabs) saves as empty, so the status stays pending.
        foreach (self::FIELDS as $field) {
            $value = $this->input($field);
            if (is_string($value) && trim($value) === '') {
                $this->merge([$field => null]);
            }
        }
    }

    /**
     * The values to save: the BOR number and form code always (missing means empty), the CHED date only when sent.
     *
     * @return array{bor_resolution: ?string, form_code: ?string, ched_noted_on?: ?string}
     */
    public function details(): array
    {
        $validated = $this->validated();

        return [
            'bor_resolution' => $validated['bor_resolution'] ?? null,
            'form_code' => $validated['form_code'] ?? null,
            ...(array_key_exists('ched_noted_on', $validated) ? ['ched_noted_on' => $validated['ched_noted_on']] : []),
        ];
    }
}
