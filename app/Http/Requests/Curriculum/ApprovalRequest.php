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
        ];
    }

    public function messages(): array
    {
        return [
            'confirmed.accepted' => 'Confirm this action before changing the curriculum status.',
            'remarks.required_if' => 'Enter remarks explaining the corrections needed before returning this curriculum.',
        ];
    }
}
