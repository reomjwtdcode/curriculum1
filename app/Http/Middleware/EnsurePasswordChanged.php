<?php

namespace App\Http\Middleware;

use App\Services\Curriculum\Access\AccountManager;
use Closure;
use Illuminate\Http\Request;

/**
 * With the module's own login on (MD/32): someone still using a temporary password from the Super Admin can only open
 * the Change password page (and sign out) until they choose their own.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next)
    {
        if (config('curriculum_access.own_login') && $request->user()?->must_change_password) {
            if ($request->expectsJson()) {
                return CurriculumAuthenticated::refuse(AccountManager::MUST_CHANGE_PASSWORD, 403);
            }

            return redirect()->route('account.password');
        }

        return $next($request);
    }
}
