<?php

declare(strict_types=1);

namespace App\Data\Auth;

/**
 * What a host code or session stands for: one user on one project, and the page of the host to
 * open after sign-in.
 */
final readonly class HostGrantData
{
    public function __construct(
        public int $projectId,
        public int $userId,
        public string $path = '/',
    ) {}

    /**
     * @param  mixed  $stored  A value read back from the cache.
     */
    public static function fromStored(mixed $stored): ?self
    {
        if (! is_array($stored) || ! is_int($stored['project_id'] ?? null) || ! is_int($stored['user_id'] ?? null)) {
            return null;
        }

        return new self($stored['project_id'], $stored['user_id'], is_string($stored['path'] ?? null) ? $stored['path'] : '/');
    }

    /**
     * @return array{project_id: int, user_id: int, path: string}
     */
    public function toArray(): array
    {
        return ['project_id' => $this->projectId, 'user_id' => $this->userId, 'path' => $this->path];
    }
}
