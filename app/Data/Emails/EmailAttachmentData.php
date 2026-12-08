<?php

declare(strict_types=1);

namespace App\Data\Emails;

/**
 * A file attached to an app email, kept on the local disk until its job runs.
 */
final readonly class EmailAttachmentData
{
    public function __construct(
        public string $filename,
        public string $mime,
        public int $size,
        public string $path,
    ) {}

    /**
     * @param  array{filename: string, mime: string, size: int, path: string}  $array
     */
    public static function fromArray(array $array): self
    {
        return new self($array['filename'], $array['mime'], $array['size'], $array['path']);
    }

    /**
     * @return array{filename: string, mime: string, size: int, path: string}
     */
    public function toArray(): array
    {
        return ['filename' => $this->filename, 'mime' => $this->mime, 'size' => $this->size, 'path' => $this->path];
    }
}
