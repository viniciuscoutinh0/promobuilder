<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Data\Auth\ExportGrantData;
use App\Models\User;
use App\Models\Version;
use App\Services\Decks\DeckContract;
use App\Services\Exports\ExporterClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Short tokens that let the exporter open a published deck and read its data as one person (ADR
 * 0016). Only the hash reaches the cache. The token travels only in the deck contract's export
 * header, which nginx passes on its internal export port alone: it is never a cookie, and never
 * opens the preview.
 */
final readonly class ExportTokens
{
    /** Until then a token serves any read of its version as its person: long enough for one export. */
    public const int TTL_SECONDS = ExporterClient::TIMEOUT_SECONDS;

    public function issue(Version $version, User $user): string
    {
        $token = Str::random(64);

        Cache::put($this->key($token), ['version_id' => $version->id, 'user_id' => $user->id], self::TTL_SECONDS);

        return $token;
    }

    /**
     * The export token the request carries, in the deck contract's export header. Only on nginx's
     * export port: a request to another port may still name an app's host and reach its routes.
     */
    public static function fromRequest(Request $request): ?string
    {
        if ((int) $request->server('SERVER_PORT') !== ExporterClient::NGINX_EXPORT_PORT) {
            return null;
        }

        $token = (string) $request->headers->get(DeckContract::exportTokenHeader());

        return $token === '' ? null : $token;
    }

    /**
     * The grant of a live token whose person and version still exist.
     */
    public function find(string $token): ?ExportGrantData
    {
        $stored = $token === '' ? null : Cache::get($this->key($token));

        if (! is_array($stored) || ! is_int($stored['version_id'] ?? null) || ! is_int($stored['user_id'] ?? null)) {
            return null;
        }

        $version = Version::query()->find($stored['version_id']);
        $user = User::query()->find($stored['user_id']);

        return $version === null || $user === null ? null : new ExportGrantData($user, $version);
    }

    private function key(string $token): string
    {
        return 'export:token:'.hash('sha256', $token);
    }
}
