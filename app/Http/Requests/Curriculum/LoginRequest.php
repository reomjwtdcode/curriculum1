<?php

namespace App\Http\Requests\Curriculum;

use App\Models\User;
use App\Services\Curriculum\Access\AccountManager;
use App\Services\Curriculum\Access\AuthLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** The login form (MD/32). The 5-per-minute limit is the route's `throttle:curriculum-login`. */
class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Anyone may try to sign in.
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * The user whose email and password match and whose account is active; otherwise an error on the email field.
     * Wrong email and wrong password get the same message, so the form does not reveal which emails have accounts.
     */
    public function authenticate(AuthLog $log): User
    {
        $user = User::findByEmail($this->validated('email'));
        $provider = Auth::guard('web')->getProvider();
        if ($user === null || ! $provider->validateCredentials($user, ['password' => $this->validated('password')])) {
            $this->refuse($log, 'wrong-credentials', AccountManager::WRONG_CREDENTIALS);
        }
        if ($user->isDeactivated()) {
            $this->refuse($log, 'deactivated', AccountManager::DEACTIVATED);
        }

        return $user;
    }

    private function refuse(AuthLog $log, string $reason, string $message): never
    {
        $log->record('sign-in-failed', 'failed', null, null, ['email' => $this->validated('email'), 'reason' => $reason]);

        throw ValidationException::withMessages(['email' => $message]);
    }
}
