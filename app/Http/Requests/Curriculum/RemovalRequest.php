<?php

namespace App\Http\Requests\Curriculum;

use App\Services\Curriculum\Validation\CurriculumId;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class RemovalRequest extends FormRequest
{
    public const RETURN_FILTERS = [
        'view', 'college', 'department', 'program', 'effectiveYear', 'scope', 'status', 'sort',
        'prefix', 'code', 'keyword', 'wholePhrase', 'similarSpellings', 'differencesOnly', 'page',
    ];

    public function authorize(): bool
    {
        return Gate::allows('curricula.remove') && config('curriculum.temporary_removal_enabled');
    }

    public function rules(): array
    {
        return [
                'scope' => ['sometimes', 'required', 'in:selected,all'],
                'versions' => ['required_if:scope,selected', 'array', 'min:1', 'max:500'],
                'versions.*' => ['required', 'string', 'distinct', 'regex:'.CurriculumId::REGEX],
                'return_filters' => ['sometimes', 'array:'.implode(',', self::RETURN_FILTERS)],
                'return_filters.*' => ['nullable', 'string', 'max:180'],
            ];
    }

    public function catalogUrl(): string
    {
        return route('curricula.index', $this->validated('return_filters', []), false);
    }
}
