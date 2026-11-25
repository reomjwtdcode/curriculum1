<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Session\Middleware\AuthenticateSession;

/**
 * With the module's own login on (MD/32): a session whose stored password fingerprint no longer matches the user's
 * password is signed out, so a password change or a Super Admin reset ends every other open session. The session that
 * made the change stores the new fingerprint and keeps working. Off: does nothing (CAIS owns the session).
 */
class OwnLoginSession extends AuthenticateSession
{
    public function handle($request, Closure $next)
    {
        if (! config('curriculum_access.own_login')) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
