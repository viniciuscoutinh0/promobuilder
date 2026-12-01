<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Local-only login without Entra ID. The route exists only when PROMOBUILDER_DEV_LOGIN=true
 * and APP_ENV=local (see routes/web.php).
 */
final class DevLoginController extends Controller
{
    public function __invoke(User $user): RedirectResponse
    {
        Auth::login($user);

        return to_route('projects.index');
    }
}
