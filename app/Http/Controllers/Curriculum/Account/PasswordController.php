<?php

namespace App\Http\Controllers\Curriculum\Account;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Curriculum\RespondsAfterSaving;
use App\Http\Requests\Curriculum\ChangePasswordRequest;
use App\Services\Curriculum\Access\AccountManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Changing your own password, including the forced first change after a temporary password (MD/32). */
class PasswordController extends Controller
{
    use RespondsAfterSaving;

    public function edit(Request $request): View
    {
        return view('index', [
            'screen' => 'curriculum.shared.account.password',
            'mustChange' => (bool) $request->user()->must_change_password,
        ]);
    }

    public function update(ChangePasswordRequest $request, AccountManager $accounts): RedirectResponse
    {
        $accounts->changeOwnPassword($request->user(), $request->validated('password'));

        return $this->savedRedirect(route('curricula.index'), 'Password changed.');
    }
}
