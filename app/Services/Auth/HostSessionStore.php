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
final class HostSessionStore
{
    /**
     * Sessions already read in this request: the gateway's throttle and its authentication both
     * ask. Bound as scoped (AppServiceProvider), so nothing outlives the request.
     *
     * @var array<string, HostGrantData|null>
     */
    private array $found = [];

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

        $stored = [...$grant->toArray(), 'generation' => $this->generation($host, $grant->projectId)];
        Cache::put($this->sessionKey($host, $token), $stored, now()->addMinutes(self::SESSION_MINUTES));

        return $token;
    }

    public function find(HostKind $host, string $token): ?HostGrantData
    {
        $key = $this->sessionKey($host, $token);

        if (! array_key_exists($key, $this->found)) {
            $this->found[$key] = $this->read($host, $token);
        }

        return $this->found[$key];
    }

    /**
     * Signs one person out of one host: their token no longer opens anything, not even a file
     * whose check was remembered a moment ago.
     */
    public function end(HostKind $host, string $token, int $projectId): void
    {
        $key = $this->sessionKey($host, $token);

        Cache::forget($key);
        Cache::forget("{$key}:check:{$projectId}");
        unset($this->found[$key]);
    }

    private function read(HostKind $host, string $token): ?HostGrantData
    {
        $stored = Cache::get($this->sessionKey($host, $token));
        $grant = HostGrantData::fromStored($stored);

        if ($grant === null || ($stored['generation'] ?? 0) !== $this->generation($host, $grant->projectId)) {
            return null;
        }

        return $grant;
    }

    /**
     * Ends every session of one project on one kind of host: sessions are keyed by token, so a
     * counter per project marks the older ones as gone.
     */
    public function endSessions(HostKind $host, int $projectId): void
    {
        Cache::forever($this->generationKey($host, $projectId), $this->generation($host, $projectId) + 1);
        $this->found = [];
    }

    private function generation(HostKind $host, int $projectId): int
    {
        return (int) Cache::get($this->generationKey($host, $projectId), 0);
    }

    private function generationKey(HostKind $host, int $projectId): string
    {
        return "{$host->value}:sessions:{$projectId}:generation";
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $check  Throws when the check fails: a failure is never remembered.
     * @return T The result of $check, remembered for CHECK_CACHE_SECONDS for this session and project.
     */
    public function rememberCheck(HostKind $host, string $token, int $projectId, Closure $check): mixed
    {
        $key = $this->sessionKey($host, $token).":check:{$projectId}"; // end() forgets it too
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
