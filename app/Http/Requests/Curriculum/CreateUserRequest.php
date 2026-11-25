<?php

namespace App\Http\Requests\Curriculum;

use App\Models\User;
use App\Services\Curriculum\Access\Roles;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Add user on Manage access (MD/32). College and department are checked by AccessManager::assignDepartment. */
class CreateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Route Gate (curricula.manage-access) and AccountManager authorize the actor.
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // Ignores capitals: older accounts (e.g. from CAIS) may have stored their email with some.
            'email' => ['required', 'email', 'max:255', function (string $attribute, mixed $value, Closure $fail) {
                if (is_string($value) && User::findByEmail($value) !== null) {
                    $fail('An account with this email already exists.');
                }
            }],
            'role' => ['required', Rule::in(array_keys(Roles::PERMISSIONS))],
            'college' => ['nullable', 'string'],
            'department' => ['nullable', 'string'],
            // Never trimmed (TrimStrings::$except).
            'temporary_password' => ['required', 'string', 'min:8'],
        ];
    }
}
