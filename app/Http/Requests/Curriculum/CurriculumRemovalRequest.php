<?php

namespace App\Http\Requests\Curriculum;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class CurriculumRemovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('curricula.remove') && config('curriculum.temporary_removal_enabled');
    }

    public function rules(): array
    {
        return [
                'scope' => ['sometimes', 'required', 'in:selected,all'],
                'versions' => ['required_if:scope,selected', 'array', 'min:1', 'max:500'],
                'versions.*' => ['required', 'string', 'distinct', 'regex:/\A(?:manual|import)-[a-f0-9]{64}\z/'],
            ];
    }
}
