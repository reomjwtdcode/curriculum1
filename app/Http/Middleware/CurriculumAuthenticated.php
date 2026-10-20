<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CurriculumAuthenticated
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->user()) {
            if (app()->environment('local') && config('curriculum_access.local_preview') && ! $request->expectsJson()) {
                return redirect()->route('curricula.preview');
            }
            abort(401, 'Sign in through CAIS to access the curriculum module.');
        }

        return $next($request);
    }
}
