<?php

declare(strict_types=1);

namespace App\Data\Files;

use App\Models\ProjectFile;

/**
 * What became of a batch of uploads: the files kept, and each file refused with its reason.
 */
final readonly class StoredUploadsData
{
    /**
     * One notice per refused file, in pt-BR, for the person (shown as toasts).
     *
     * @var list<string>
     */
    public array $refusals;

    /**
     * @param  list<ProjectFile>  $files
     * @param  list<RefusedUploadData>  $refused
     */
    public function __construct(
        public array $files,
        public array $refused,
    ) {
        $this->refusals = array_map(fn (RefusedUploadData $refusal): string => $refusal->message(), $refused);
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        return array_map(fn (ProjectFile $file): int => $file->id, $this->files);
    }
}
