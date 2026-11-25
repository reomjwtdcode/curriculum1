<?php

namespace App\Http\Middleware;

use App\Http\Resources\Curriculum\ModuleResponse;
use App\Services\Curriculum\Access\AccountManager;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CurriculumAuthenticated
{
    public function handle(Request $request, Closure $next)
    {
        if (config('curriculum_access.own_login')) {
            return $this->ownLogin($request, $next);
        }
        if (! $request->user()) {
            if (app()->environment('local') && config('curriculum_access.local_preview') && ! $request->expectsJson()) {
                return redirect()->route('curricula.preview');
            }
            abort(401, 'Sign in through CAIS to access the curriculum module.');
        }

        return $next($request);
    }

    /** The module's own login (MD/32): guests go to the login page; a deactivated account is signed out at once. */
    private function ownLogin(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user) {
            if ($request->expectsJson()) {
                return self::refuse(AccountManager::SIGN_IN_REQUIRED, 401);
            }

            return redirect()->guest(route('login'));
        }
        if ($user->isDeactivated()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            if ($request->expectsJson()) {
                return self::refuse(AccountManager::DEACTIVATED, 401);
            }

            return redirect()->route('login')->withErrors(['email' => AccountManager::DEACTIVATED]);
        }

        return $next($request);
    }

    /**
     * The module's JSON error reply with the real reason. (abort() would not do: the exception handler replaces the
     * message of every JSON error with a fixed text per status.)
     */
    public static function refuse(string $message, int $status): JsonResponse
    {
        return (new ModuleResponse(null, $message, false))->response()->setStatusCode($status);
    }
}
