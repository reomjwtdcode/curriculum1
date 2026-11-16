<?php

namespace App\Http\Requests\Curriculum;

use App\Data\Curriculum\ReviewChange;
use App\Services\Curriculum\Validation\CurriculumId;
use Illuminate\Foundation\Http\FormRequest;

class ReviewManagementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('curricula.manage-review') ?? false;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'in:delete-remark,reset-status'],
            'review_token' => ['required', 'regex:/\A[a-f0-9]{64}\z/'],
            'remark_key' => ['required_if:action,delete-remark', 'nullable', 'regex:/\A(?:current|[0-9]+)\z/'],
            'confirmed' => ['accepted'],
            'catalog_curriculum' => ['sometimes', 'regex:'.CurriculumId::REGEX],
            'return_filters' => ['sometimes', 'array:'.implode(',', RemovalRequest::RETURN_FILTERS)],
            'return_filters.*' => ['nullable', 'string', 'max:180'],
        ];
    }

    public function change(): ReviewChange
    {
        return new ReviewChange($this->validated('action'), $this->validated('review_token'), $this->validated('remark_key'), (string) $this->user()->getKey());
    }
}
