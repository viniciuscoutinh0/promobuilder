<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\SyncEntraUser;
use App\Data\Auth\EntraUserData;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use RuntimeException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

final class EntraController extends Controller
{
    public function redirect(): SymfonyRedirectResponse
    {
        if (blank(config('services.azure.tenant'))) {
            throw new RuntimeException('AZURE_TENANT_ID is not configured; refusing to log in through the "common" tenant.');
        }

        return Socialite::driver('azure')->redirect();
    }

    public function callback(Request $request, SyncEntraUser $syncEntraUser): RedirectResponse
    {
        try {
            $entraUser = Socialite::driver('azure')->user();
        } catch (Throwable $exception) {
            report($exception);

            return to_route('login')->with('error', 'Não foi possível entrar com a Microsoft. Tente novamente.');
        }

        $user = $syncEntraUser->handle(EntraUserData::fromSocialite($entraUser));

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(route('projects.index'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }
}
