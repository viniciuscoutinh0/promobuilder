<?php

declare(strict_types=1);

namespace App\Actions\Files;

use App\Models\ProjectFile;
use Illuminate\Support\Facades\Storage;

/**
 * Removes a project file and its extracted text. Copies already made into the app's code (an
 * image in public/, a seed migration) stay with the versions they belong to.
 */
final readonly class DeleteProjectFile
{
    public function handle(ProjectFile $file): void
    {
        Storage::disk(config('promobuilder.files.disk'))->delete($file->path);
        $file->delete();
    }
}
