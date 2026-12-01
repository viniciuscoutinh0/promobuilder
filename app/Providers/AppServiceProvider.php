<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Controllers\Preview\PreviewController;
use App\Http\Controllers\Publishing\PublishedAppController;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\User;
use App\Queries\Admin\PendingGrantsCountQuery;
use App\Queries\Projects\ProjectsForUserQuery;
use App\Services\AppData\AppTableStore;
use App\Services\Auth\HostCookie;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Azure\AzureExtendSocialite;
use SocialiteProviders\Manager\SocialiteWasCalled;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One SQLite connection per app database within a request (form request and controller share it).
        $this->app->scoped(AppTableStore::class);
    }

    public function boot(): void
    {
        Event::listen(SocialiteWasCalled::class, [AzureExtendSocialite::class, 'handle']);

        // Stable names in project_data_grants.grantable_type, independent of class names.
        Relation::morphMap(['dataset' => Dataset::class, 'named_query' => NamedQuery::class]);

        Gate::define('admin', fn (User $user): bool => $user->is_admin);

        // Admins see in the navigation how many data access requests wait for them.
        // The sidebar: recent projects, the search palette and the pending access requests of admins.
        View::composer(['layouts.app', 'layouts::app'], function (ViewContract $view): void {
            $user = Auth::user();
            $projects = $user === null ? new Collection : app(ProjectsForUserQuery::class)->handle($user);

            $view->with([
                'pendingGrants' => Gate::allows('admin') ? app(PendingGrantsCountQuery::class)->handle() : 0,
                'recentProjects' => $projects->take(5),
                'searchProjects' => $projects,
            ]);
        });

        // Per app session (or IP without one), checked before any database work.
        RateLimiter::for('app-api', function (Request $request): Limit {
            $session = (string) ($request->cookie(HostCookie::name(PreviewController::COOKIE)) ?? $request->cookie(HostCookie::name(PublishedAppController::COOKIE)));
            $key = $request->getHost().':'.($session !== '' ? hash('sha256', $session) : $request->ip());

            return Limit::perMinute((int) config('promobuilder.apps.requests_per_minute'))->by($key);
        });
    }
}
