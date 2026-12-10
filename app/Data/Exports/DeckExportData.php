<?php

declare(strict_types=1);

namespace App\Data\Exports;

use App\Enums\DeckExportFormat;
use App\Enums\DeckExportStatus;

/**
 * One export of a published deck for one person, as kept in the cache.
 */
final readonly class DeckExportData
{
    public function __construct(
        public string $id,
        public int $projectId,
        public int $versionId,
        public int $userId,
        public DeckExportFormat $format,
        public DeckExportStatus $status,
        /** Unix time of the request. */
        public int $requestedAt,
        /** Unix time the file was ready, or the export failed. */
        public ?int $finishedAt = null,
        /** Why it failed, for the person. */
        public ?string $message = null,
    ) {}

    public function with(DeckExportStatus $status, ?int $finishedAt = null, ?string $message = null): self
    {
        return new self($this->id, $this->projectId, $this->versionId, $this->userId, $this->format, $status, $this->requestedAt, $finishedAt, $message);
    }

    public static function fromStored(mixed $stored): ?self
    {
        if (! is_array($stored)) {
            return null;
        }

        $format = DeckExportFormat::tryFrom((string) ($stored['format'] ?? ''));
        $status = DeckExportStatus::tryFrom((string) ($stored['status'] ?? ''));

        if ($format === null || $status === null || ! is_string($stored['id'] ?? null)) {
            return null;
        }

        return new self(
            $stored['id'],
            (int) $stored['project_id'],
            (int) $stored['version_id'],
            (int) $stored['user_id'],
            $format,
            $status,
            (int) $stored['requested_at'],
            isset($stored['finished_at']) ? (int) $stored['finished_at'] : null,
            isset($stored['message']) ? (string) $stored['message'] : null,
        );
    }

    /**
     * @return array<string, int|string|null>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->projectId,
            'version_id' => $this->versionId,
            'user_id' => $this->userId,
            'format' => $this->format->value,
            'status' => $this->status->value,
            'requested_at' => $this->requestedAt,
            'finished_at' => $this->finishedAt,
            'message' => $this->message,
        ];
    }
}
