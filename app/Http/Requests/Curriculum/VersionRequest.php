<?php

namespace App\Http\Requests\Curriculum;

use App\Data\Curriculum\VersionChange;
use Illuminate\Foundation\Http\FormRequest;

class VersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('curricula.manage-version') ?? false;
    }

    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'expected_version' => ['required', 'integer', 'min:1', 'max:2147483647'],
        ];
    }

    public function change(): VersionChange
    {
        return new VersionChange((int) $this->validated('version'), (int) $this->validated('expected_version'), (string) $this->user()->getKey());
    }
}
