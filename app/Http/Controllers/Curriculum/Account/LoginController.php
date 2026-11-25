<?php

namespace App\Http\Controllers\Curriculum\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Curriculum\LoginRequest;
use App\Services\Curriculum\Access\AuthLog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The module's own login page, signing in and signing out (MD/32). Only while `curriculum_access.own_login` is on. */
class LoginController extends Controller
{
    public function create(): View
    {
        return view('index', [
            'screen' => 'curriculum.shared.account.login',
            // The developer's shortcut to the sample users (/local/roles), on their own computer only.
            'showSampleRoles' => app()->environment('local') && config('curriculum_access.local_preview'),
        ]);
    }

    public function store(LoginRequest $request, AuthLog $log): RedirectResponse
    {
        $user = $request->authenticate($log);
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $log->record('sign-in', 'success', $user);

        return redirect()->intended(route('curricula.index'));
    }

    public function destroy(Request $request, AuthLog $log): RedirectResponse
    {
        $log->record('sign-out', 'success', $request->user());
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('curriculum-success', 'You have signed out.');
    }
}
