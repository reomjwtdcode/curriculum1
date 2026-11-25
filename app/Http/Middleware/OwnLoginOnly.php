<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Routes of the module's own login (MD/32) do not exist while the switch `curriculum_access.own_login` is off. */
class OwnLoginOnly
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(config('curriculum_access.own_login'), 404);

        return $next($request);
    }
}
