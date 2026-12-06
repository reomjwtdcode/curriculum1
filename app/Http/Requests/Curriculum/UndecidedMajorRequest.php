<?php

namespace App\Http\Requests\Curriculum;

use Illuminate\Foundation\Http\FormRequest;

class UndecidedMajorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('curricula.manage-version') ?? false;
    }

    /** An empty choice means "None: students without a major get no curriculum". */
    public function rules(): array
    {
        return ['major_id' => ['nullable', 'integer', 'min:1', 'max:9223372036854775807']];
    }

    /** The chosen major, or null for none. */
    public function majorId(): ?int
    {
        $value = $this->validated('major_id');

        return $value === null ? null : (int) $value;
    }
}
