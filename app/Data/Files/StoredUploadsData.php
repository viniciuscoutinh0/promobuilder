<?php

declare(strict_types=1);

namespace App\Data\Files;

use App\Models\ProjectFile;

/**
 * What became of a batch of uploads: the files kept, and one notice per file refused, telling the
 * person why (shown as toasts).
 */
final readonly class StoredUploadsData
{
    /**
     * @param  list<ProjectFile>  $files
     * @param  list<string>  $refusals
     */
    public function __construct(
        public array $files,
        public array $refusals,
    ) {}

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        return array_map(fn (ProjectFile $file): int => $file->id, $this->files);
    }
}
