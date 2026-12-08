<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\Auth\EntraDirectoryUnavailable;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Reads what the Entra login itself does not bring, with the person's own Graph token (User.Read).
 */
final class EntraDirectory
{
    private const string MANAGER_URL = 'https://graph.microsoft.com/v1.0/me/manager?$select=mail,userPrincipalName';

    /**
     * Email of the person's direct manager, or null when Entra has none.
     *
     * @throws EntraDirectoryUnavailable When Graph does not answer: the caller keeps what it knew.
     */
    public function managerEmail(string $token): ?string
    {
        $proxy = config('services.azure.proxy');

        try {
            $response = Http::withToken($token)->acceptJson()->timeout(5)
                ->withOptions(blank($proxy) ? [] : ['proxy' => $proxy])
                ->get(self::MANAGER_URL);
        } catch (Throwable $exception) {
            throw EntraDirectoryUnavailable::because($exception);
        }

        if ($response->notFound()) {
            return null;
        }

        if ($response->failed()) {
            throw EntraDirectoryUnavailable::because($response->toException() ?? new RuntimeException('Graph answered '.$response->status()));
        }

        $email = $response->json('mail') ?? $response->json('userPrincipalName');

        return is_string($email) && $email !== '' ? mb_strtolower($email) : null;
    }
}
