<?php

namespace App\Http\Requests\Curriculum;

use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CurriculumMajorsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route group's import-curricula Gate is the HTTP authorization boundary.
        return true;
    }

    public function rules(): array
    {
        $options = app(ProgramManifest::class)->entryOptions();

        return ['program' => ['required', 'string', Rule::in(array_column($options['programOptions'], 'id'))]];
    }
}
