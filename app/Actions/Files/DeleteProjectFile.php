<?php

declare(strict_types=1);

namespace App\Actions\Files;

use App\Models\ProjectFile;
use App\Services\Files\ProjectFileStorage;

/**
 * Removes a project file and its extracted text. Copies already made into the app's code (an
 * image in public/, a seed migration) stay with the versions they belong to.
 */
final readonly class DeleteProjectFile
{
    public function __construct(private ProjectFileStorage $storage) {}

    public function handle(ProjectFile $file): void
    {
        $this->storage->delete($file->path);
        $file->delete();
    }
}
