<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\SyncEntraUser;
use App\Data\Auth\EntraManagerData;
use App\Data\Auth\EntraUserData;
use App\Exceptions\Auth\EntraDirectoryUnavailable;
use App\Exceptions\Auth\EntraNotConfigured;
use App\Services\Auth\EntraDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

final class EntraController
{
    public function redirect(): SymfonyRedirectResponse
    {
        if (blank(config('services.azure.tenant'))) {
            throw EntraNotConfigured::missingTenant();
        }

        return Socialite::driver('azure')->redirect();
    }

    public function callback(Request $request, SyncEntraUser $syncEntraUser, EntraDirectory $directory): RedirectResponse
    {
        try {
            $entraUser = Socialite::driver('azure')->user();
        } catch (Throwable $exception) {
            report($exception);

            return to_route('login')->with('error', 'Não foi possível entrar com a Microsoft. Tente novamente.');
        }

        $user = $syncEntraUser->handle(EntraUserData::fromSocialite($entraUser, $this->manager($entraUser, $directory)));

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(route('projects.index'));
    }

    /**
     * The direct manager, or what the person already had when Graph cannot tell: the profile is a
     * convenience, never a reason to refuse the login.
     */
    private function manager(SocialiteUser $entraUser, EntraDirectory $directory): EntraManagerData
    {
        $token = $entraUser->token ?? null;

        if (! is_string($token)) {
            return EntraManagerData::unknown();
        }

        try {
            return EntraManagerData::known($directory->managerEmail($token));
        } catch (EntraDirectoryUnavailable $exception) {
            report($exception);

            return EntraManagerData::unknown();
        }
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }
}
