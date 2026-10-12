<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The host CAIS must replace this ability with its real import permission before deployment.
        Gate::define('import-curricula', fn ($user = null) => app()->environment(['local', 'testing']));
        RateLimiter::for('curriculum-extract', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('curriculum-save', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
    }
}
