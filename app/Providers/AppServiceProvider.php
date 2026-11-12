<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Controllers\Preview\PreviewController;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\User;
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
    public function register(): void {}

    public function boot(): void
    {
        Event::listen(SocialiteWasCalled::class, [AzureExtendSocialite::class, 'handle']);

        // Stable names in project_data_grants.grantable_type, independent of class names.
        Relation::morphMap(['dataset' => Dataset::class, 'named_query' => NamedQuery::class]);

        Gate::define('admin', fn (User $user): bool => $user->is_admin);

        // Per app session (or IP without one), checked before any database work.
        RateLimiter::for('app-api', function (Request $request): Limit {
            $session = (string) $request->cookie(PreviewController::COOKIE);
            $key = $request->getHost().':'.($session !== '' ? hash('sha256', $session) : $request->ip());

            return Limit::perMinute((int) config('promobuilder.apps.requests_per_minute'))->by($key);
        });
    }
}
