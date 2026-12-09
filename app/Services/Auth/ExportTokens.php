<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Data\Auth\ExportGrantData;
use App\Models\User;
use App\Models\Version;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Short tokens that let the exporter open a published deck and read its data as one person (ADR
 * 0016). Only the hash reaches the cache. The token travels only in the HEADER, which nginx passes
 * on its internal export port alone: it is never a cookie, and never opens the preview.
 */
final readonly class ExportTokens
{
    public const string HEADER = 'X-PB-Export';

    public const int TTL_SECONDS = 300;

    public function issue(Version $version, User $user): string
    {
        $token = Str::random(64);
        $grant = new ExportGrantData($version->project_id, $version->id, $user->id);

        Cache::put($this->key($token), $grant->toArray(), self::TTL_SECONDS);

        return $token;
    }

    public function find(string $token): ?ExportGrantData
    {
        return $token === '' ? null : ExportGrantData::fromStored(Cache::get($this->key($token)));
    }

    private function key(string $token): string
    {
        return 'export:token:'.hash('sha256', $token);
    }
}
