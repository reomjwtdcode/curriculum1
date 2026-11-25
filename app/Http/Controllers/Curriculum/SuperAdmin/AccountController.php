<?php

namespace App\Http\Controllers\Curriculum\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Curriculum\RespondsAfterSaving;
use App\Http\Requests\Curriculum\AccountStatusRequest;
use App\Http\Requests\Curriculum\CreateUserRequest;
use App\Http\Requests\Curriculum\ResetPasswordRequest;
use App\Models\User;
use App\Services\Curriculum\Access\AccountManager;
use Illuminate\Http\RedirectResponse;

/** The Super Admin's account tools on Manage access (MD/32): Add user, Reset password, Deactivate / Reactivate. */
class AccountController extends Controller
{
    use RespondsAfterSaving;

    public function store(CreateUserRequest $request, AccountManager $accounts): RedirectResponse
    {
        $input = $request->validated();
        $accounts->create(
            $request->user(),
            $input['name'],
            $input['email'],
            $input['role'],
            $input['college'] ?? null,
            $input['department'] ?? null,
            $input['temporary_password'],
        );

        return $this->savedRedirect(route('curricula.access'), 'User created.');
    }

    public function password(ResetPasswordRequest $request, User $user, AccountManager $accounts): RedirectResponse
    {
        $accounts->resetPassword($request->user(), $user, $request->validated('temporary_password'));

        return $this->savedRedirect(route('curricula.access'), 'Password reset. They will choose their own at next sign-in.');
    }

    public function status(AccountStatusRequest $request, User $user, AccountManager $accounts): RedirectResponse
    {
        $active = $request->boolean('active');
        $accounts->setActive($request->user(), $user, $active);

        return $this->savedRedirect(route('curricula.access'), $active ? 'Account reactivated.' : 'Account deactivated.');
    }
}
