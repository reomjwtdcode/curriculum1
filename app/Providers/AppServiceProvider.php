<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;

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
    }
}
