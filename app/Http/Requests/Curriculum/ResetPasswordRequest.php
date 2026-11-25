<?php

namespace App\Http\Requests\Curriculum;

use Illuminate\Foundation\Http\FormRequest;

/** Reset password on Manage access (MD/32). */
class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Route Gate (curricula.manage-access) and AccountManager authorize the actor.
    }

    public function rules(): array
    {
        return ['temporary_password' => ['required', 'string', 'min:8']]; // Never trimmed (TrimStrings::$except).
    }
}
