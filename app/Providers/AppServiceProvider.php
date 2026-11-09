<?php

namespace App\Providers;

use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(ProgramManifest::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('access-curricula', fn ($user) => app(AccessScope::class)->canEnter($user));
        Gate::define('import-curricula', fn ($user) => $user->hasAnyPermission(['curricula.create', 'curricula.edit-draft', 'curricula.revise-approved']));
        Gate::define('edit-curriculum', fn ($user, array $record) => app(AccessScope::class)->canEdit($user, $record));
        Gate::define('download-curriculum', fn ($user, array $record) => app(AccessScope::class)->canDownload($user, $record));
        Gate::define('manage-curriculum-drafts', fn ($user) => $user->hasAnyPermission(['curricula.create', 'curricula.revise-approved']));
        Gate::define('submit-curriculum', fn ($user, array $record) => app(AccessScope::class)->canSubmit($user, $record));
        RateLimiter::for('curriculum-extract', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('curriculum-save', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
    }
}
