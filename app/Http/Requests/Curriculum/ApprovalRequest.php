<?php

namespace App\Http\Requests\Curriculum;

use App\Services\Curriculum\Approval\ApprovalService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The approval service checks record access and the requested transition.
    }

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['submit', ...array_keys(ApprovalService::DECISIONS)])],
            'confirmed' => ['accepted'],
            'remarks' => ['nullable', 'string', 'max:2000', 'required_if:action,return-draft,return-ched'],
            // Recording CHED's approval ("Approved by OLOI and CHED", "Approved by CHED") needs the date CHED noted
            // the contents; every other action ignores the field.
            'ched_noted_on' => [
                'exclude_unless:action,approve', 'required', 'date_format:Y-m-d',
                'before_or_equal:'.now(config('curriculum.timezone'))->toDateString(),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'confirmed.accepted' => 'Confirm this action before changing the curriculum status.',
            'remarks.required_if' => 'Enter remarks explaining the corrections needed before returning this curriculum.',
            'ched_noted_on.required' => 'Enter the date CHED noted the contents.',
            'ched_noted_on.date_format' => 'Enter a valid date.',
            'ched_noted_on.before_or_equal' => 'The CHED date cannot be in the future.',
        ];
    }
}
