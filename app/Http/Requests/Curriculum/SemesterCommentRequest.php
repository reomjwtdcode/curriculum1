<?php

namespace App\Http\Requests\Curriculum;

use Illuminate\Foundation\Http\FormRequest;

class SemesterCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // SemesterComments checks the record (returned, and editable by this user).
    }

    public function rules(): array
    {
        return [
            'year_level' => ['required', 'integer', 'between:1,10'],
            'semester' => ['required', 'integer', 'between:1,3'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return ['comment.max' => 'Keep the comment under 2,000 characters.'];
    }
}
