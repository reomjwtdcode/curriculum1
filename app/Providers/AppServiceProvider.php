<?php

namespace App\Providers;

use App\Policies\CurriculumPolicy;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Access\AuthLog;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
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
        Paginator::defaultView('pagination::numbered');
        Paginator::defaultSimpleView('pagination::previous-next');

        // Coarse, user-level Gates (no record): used by route middleware and menus.
        Gate::define('access-curricula', fn ($user) => app(AccessScope::class)->canEnter($user));
        Gate::define('import-curricula', fn ($user) => $user->canAny(['curricula.create', 'curricula.edit-draft', 'curricula.revise-approved']));
        Gate::define('manage-curriculum-drafts', fn ($user) => $user->canAny(['curricula.create', 'curricula.revise-approved']));
        // Record Gates for catalog arrays (e.g. Blade @can('edit-curriculum', [$record])): the same CurriculumPolicy
        // methods that model checks use ($user->can('edit', $proposal)).
        Gate::define('edit-curriculum', [CurriculumPolicy::class, 'edit']);
        Gate::define('submit-curriculum', [CurriculumPolicy::class, 'submit']);
        Gate::define('download-curriculum', [CurriculumPolicy::class, 'download']);
        Gate::define('download-ched-submission', [CurriculumPolicy::class, 'downloadChedSubmission']);
        Gate::define('manage-oad-details', [CurriculumPolicy::class, 'manageOadDetails']);
        Gate::define('view-change-log', [CurriculumPolicy::class, 'viewChangeLog']);
        Gate::define('download-change-log', [CurriculumPolicy::class, 'downloadChangeLog']);
        // Limits count per signed-in user (many Chairs share one campus IP); the IP is only a fallback.
        RateLimiter::for('curriculum-extract', fn (Request $request) => Limit::perMinute(5)
            ->by($request->user()?->getKey() ?? $request->ip()));
        RateLimiter::for('curriculum-save', fn (Request $request) => Limit::perMinute(30)
            ->by($request->user()?->getKey() ?? $request->ip()));
        // Live preview on the entry page: one request per pause in typing (MD/24, MD/25).
        RateLimiter::for('curriculum-preview', fn (Request $request) => Limit::perMinute(120)
            ->by($request->user()?->getKey() ?? $request->ip()));
        // The login form (MD/32): 5 tries per minute for one email from one address.
        RateLimiter::for('curriculum-login', fn (Request $request) => Limit::perMinute(5)
            ->by(mb_strtolower(trim((string) $request->input('email'))).'|'.$request->ip())
            ->response(function (Request $request, array $headers) {
                // The field was not validated here; record it only if it is an email (not, say, a mistyped password).
                $email = mb_strtolower(trim((string) $request->input('email')));
                app(AuthLog::class)->record('sign-in-failed', 'failed', null, null, [
                    'email' => filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null,
                    'reason' => 'too-many-attempts',
                ]);

                return back()->withErrors(['email' => 'Too many attempts. Try again in '.$headers['Retry-After'].' seconds.'])
                    ->onlyInput('email');
            }));
    }
}
