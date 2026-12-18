<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\GrantableKind;
use App\Enums\HostKind;
use App\Models\User;
use App\Services\AppData\AppTableStore;
use App\Services\Auth\HostCookie;
use App\Services\Auth\HostSessionStore;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Azure\AzureExtendSocialite;
use SocialiteProviders\Manager\SocialiteWasCalled;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(HostSessionStore::class);

        // One SQLite connection per app database within a request (form request and controller share it).
        $this->app->scoped(AppTableStore::class);
    }

    public function boot(): void
    {
        Event::listen(SocialiteWasCalled::class, [AzureExtendSocialite::class, 'handle']);

        // Stable names in grantable_type of data_grants and project_data_sources, independent of class names.
        Relation::morphMap(GrantableKind::morphMap());

        Gate::define('admin', fn (User $user): bool => $user->is_admin);

        RateLimiter::for('app-api', function (Request $request): Limit {
            // Only a live session counts apart from its address: a public app (ADR 0024) answers made-up
            // cookies too, and a new one per request must not buy a new limit.
            $host = $request->cookie(HostCookie::name(HostKind::Preview)) !== null ? HostKind::Preview : HostKind::App;
            $session = (string) $request->cookie(HostCookie::name($host));
            $live = $session !== '' && app(HostSessionStore::class)->find($host, $session) !== null;
            $key = $request->getHost().':'.($live ? hash('sha256', $session) : $request->ip());

            return Limit::perMinute((int) config('promobuilder.apps.requests_per_minute'))->by($key);
        });
    }
}
