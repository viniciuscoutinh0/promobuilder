<?php

declare(strict_types=1);

namespace App\Data\Projects;

use App\Enums\BuildStatus;

/**
 * A version created or whose build changed state, as VersionUpdated broadcasts it.
 */
final readonly class VersionUpdateData
{
    public function __construct(
        public int $versionId,
        public int $number,
        public BuildStatus $buildStatus,
    ) {}

    /**
     * @param  array{version_id: int, number: int, build_status: string}  $payload
     */
    public static function fromPayload(array $payload): self
    {
        return new self((int) $payload['version_id'], (int) $payload['number'], BuildStatus::from($payload['build_status']));
    }

    /**
     * @return array{version_id: int, number: int, build_status: string}
     */
    public function toPayload(): array
    {
        return ['version_id' => $this->versionId, 'number' => $this->number, 'build_status' => $this->buildStatus->value];
    }
}
