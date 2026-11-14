<?php

declare(strict_types=1);

namespace App\Services\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Carries the platform login to another host (preview or published app): a one-time code issued
 * by the platform becomes a session token in a cookie of that host. Only hashes reach the cache.
 *
 * The scope ("preview", "app") keeps codes and sessions of one kind of host from opening the other.
 */
final readonly class HostSessionStore
{
    /**
     * @param  array<string, mixed>  $grant
     */
    public function issueCode(string $scope, array $grant, int $ttlSeconds): string
    {
        $code = Str::random(48);

        Cache::put($this->codeKey($scope, $code), $grant, $ttlSeconds);

        return $code;
    }

    /**
     * @return array<string, mixed>|null The grant, once: a used, expired or unknown code gives null.
     */
    public function consumeCode(string $scope, string $code): ?array
    {
        $key = $this->codeKey($scope, $code);

        // Cache::pull is get + forget: the lock makes consuming the one-time code atomic.
        $grant = Cache::lock($key.':lock', 10)->get(fn (): mixed => Cache::pull($key));

        return is_array($grant) ? $grant : null;
    }

    /**
     * @param  array<string, mixed>  $grant
     */
    public function start(string $scope, array $grant, int $minutes): string
    {
        $token = Str::random(64);

        Cache::put($this->sessionKey($scope, $token), $grant, now()->addMinutes($minutes));

        return $token;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $scope, string $token): ?array
    {
        if ($token === '') {
            return null;
        }

        $grant = Cache::get($this->sessionKey($scope, $token));

        return is_array($grant) ? $grant : null;
    }

    /**
     * Cache key derived from a session, for short-lived results tied to it.
     */
    public function sessionKey(string $scope, string $token): string
    {
        return "{$scope}:session:".hash('sha256', $token);
    }

    public function codeKey(string $scope, string $code): string
    {
        return "{$scope}:code:".hash('sha256', $code);
    }
}
