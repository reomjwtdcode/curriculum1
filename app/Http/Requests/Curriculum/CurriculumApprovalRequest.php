<?php

namespace App\Http\Requests\Curriculum;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CurriculumApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The approval service checks record access and the requested transition.
    }

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['submit', 'approve', 'return'])],
            'confirmed' => ['accepted'],
            'remarks' => ['nullable', 'string', 'max:2000', 'required_if:action,return'],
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
