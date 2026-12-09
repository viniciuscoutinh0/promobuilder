<?php

declare(strict_types=1);

namespace App\Data\Auth;

/**
 * What an export token stands for: one person reading one published version of one deck (ADR 0016).
 */
final readonly class ExportGrantData
{
    public function __construct(
        public int $projectId,
        public int $versionId,
        public int $userId,
    ) {}

    /**
     * @param  mixed  $stored  A value read back from the cache.
     */
    public static function fromStored(mixed $stored): ?self
    {
        if (! is_array($stored) || ! is_int($stored['project_id'] ?? null) || ! is_int($stored['version_id'] ?? null) || ! is_int($stored['user_id'] ?? null)) {
            return null;
        }

        return new self($stored['project_id'], $stored['version_id'], $stored['user_id']);
    }

    /**
     * @return array{project_id: int, version_id: int, user_id: int}
     */
    public function toArray(): array
    {
        return ['project_id' => $this->projectId, 'version_id' => $this->versionId, 'user_id' => $this->userId];
    }
}
