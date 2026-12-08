<?php

declare(strict_types=1);

namespace App\Services\Auth;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Reads what the Entra login itself does not bring, with the person's own Graph token (User.Read).
 */
final class EntraDirectory
{
    private const string MANAGER_URL = 'https://graph.microsoft.com/v1.0/me/manager?$select=mail,userPrincipalName';

    /**
     * Email of the person's direct manager, or null when there is none or Graph does not answer:
     * the profile is a convenience, never a reason to refuse the login.
     */
    public function managerEmail(string $token): ?string
    {
        try {
            $response = Http::withToken($token)->acceptJson()->timeout(5)->get(self::MANAGER_URL);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        if ($response->notFound()) {
            return null;
        }

        if ($response->failed()) {
            report($response->toException());

            return null;
        }

        $email = $response->json('mail') ?? $response->json('userPrincipalName');

        return is_string($email) && $email !== '' ? mb_strtolower($email) : null;
    }
}
