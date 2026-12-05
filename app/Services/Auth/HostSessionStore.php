<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Data\Auth\HostGrantData;
use App\Enums\HostKind;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Carries the platform login to another host (preview or published app): a one-time code issued
 * by the platform becomes a session token in a cookie of that host. Only hashes reach the cache,
 * and codes and sessions of one kind of host never open the other.
 */
final readonly class HostSessionStore
{
    public const int CODE_TTL_SECONDS = 60;

    public const int SESSION_MINUTES = 720;

    /**
     * nginx asks on every file of a page: a check is remembered this long per session, so losing
     * access, a new build or a new publish takes effect within it.
     */
    public const int CHECK_CACHE_SECONDS = 5;

    public function issueCode(HostKind $host, HostGrantData $grant): string
    {
        $code = Str::random(48);

        Cache::put($this->codeKey($host, $code), $grant->toArray(), self::CODE_TTL_SECONDS);

        return $code;
    }

    /**
     * @return HostGrantData|null The grant, once: a used, expired or unknown code gives null.
     */
    public function consumeCode(HostKind $host, string $code): ?HostGrantData
    {
        $key = $this->codeKey($host, $code);

        // add() only succeeds for the first caller: of two concurrent requests, one gets the grant.
        if (! Cache::add("{$key}:used", true, self::CODE_TTL_SECONDS)) {
            return null;
        }

        return HostGrantData::fromStored(Cache::pull($key));
    }

    public function start(HostKind $host, HostGrantData $grant): string
    {
        $token = Str::random(64);

        Cache::put($this->sessionKey($host, $token), $grant->toArray(), now()->addMinutes(self::SESSION_MINUTES));

        return $token;
    }

    public function find(HostKind $host, string $token): ?HostGrantData
    {
        return HostGrantData::fromStored(Cache::get($this->sessionKey($host, $token)));
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $check  Throws when the check fails: a failure is never remembered.
     * @return T The result of $check, remembered for CHECK_CACHE_SECONDS for this session and project.
     */
    public function rememberCheck(HostKind $host, string $token, int $projectId, Closure $check): mixed
    {
        $key = $this->sessionKey($host, $token).":check:{$projectId}";
        $cached = Cache::get($key);

        if (is_array($cached) && array_key_exists('result', $cached)) {
            return $cached['result'];
        }

        $result = $check();
        Cache::put($key, ['result' => $result], self::CHECK_CACHE_SECONDS);

        return $result;
    }

    private function sessionKey(HostKind $host, string $token): string
    {
        return "{$host->value}:session:".hash('sha256', $token);
    }

    private function codeKey(HostKind $host, string $code): string
    {
        return "{$host->value}:code:".hash('sha256', $code);
    }
}
