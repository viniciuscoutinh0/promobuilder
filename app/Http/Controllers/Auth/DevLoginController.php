<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Local-only login without Entra ID (routes/web.php decides when the route exists).
 */
final class DevLoginController
{
    public function __invoke(User $user): RedirectResponse
    {
        Auth::login($user);

        return to_route('projects.index');
    }
}
