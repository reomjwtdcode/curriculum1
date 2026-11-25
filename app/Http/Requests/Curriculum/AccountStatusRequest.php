<?php

namespace App\Http\Requests\Curriculum;

use Illuminate\Foundation\Http\FormRequest;

/** Deactivate (active = 0) or reactivate (active = 1) an account on Manage access (MD/32). */
class AccountStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Route Gate (curricula.manage-access) and AccountManager authorize the actor.
    }

    public function rules(): array
    {
        return ['active' => ['required', 'boolean']];
    }
}
