<?php

declare(strict_types=1);

namespace App\Actions\Files;

use App\Enums\FileKind;
use App\Enums\ProjectFileStatus;
use App\Exceptions\Files\FileContentMismatch;
use App\Exceptions\Files\FileTypeNotAllowed;
use App\Exceptions\Files\ProjectStorageFull;
use App\Jobs\ExtractProjectFileJob;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Keeps a file uploaded to a project (docs/design.md, "Arquivos do projeto"). The original goes to
 * the files disk, outside the project's git; the record says what it is and who sent it.
 */
final readonly class StoreProjectFile
{
    /**
     * @throws FileTypeNotAllowed
     * @throws FileContentMismatch
     * @throws ProjectStorageFull
     */
    public function handle(Project $project, User $user, UploadedFile $upload): ProjectFile
    {
        $name = Str::limit($upload->getClientOriginalName(), 250, '');
        $extension = strtolower($upload->getClientOriginalExtension());
        $kind = FileKind::fromExtension($extension) ?? throw FileTypeNotAllowed::for($name);
        $mimeType = (string) $upload->getMimeType();

        // The bytes decide, not the name: a text file renamed to .png must not reach the model as an image.
        if (! $kind->matchesContent($extension, $mimeType)) {
            throw FileContentMismatch::for($name, $mimeType);
        }

        $size = (int) $upload->getSize();

        // A cache lock serializes uploads to one project on every database, so two at once cannot
        // both fit in the room left (a row lock does nothing on SQLite).
        return Cache::lock("project-files:{$project->id}", 30)->block(10, function () use ($project, $user, $upload, $name, $extension, $kind, $size): ProjectFile {
            $used = (int) $project->files()->sum('size');

            if ($used + $size > (int) config('promobuilder.files.max_project_mb') * 1024 * 1024) {
                throw ProjectStorageFull::for($project);
            }

            $disk = (string) config('promobuilder.files.disk');
            $path = (string) $upload->storeAs(
                config('promobuilder.files.directory').'/'.$project->id,
                Str::lower((string) Str::ulid()).'.'.$extension,
                $disk,
            );

            try {
                $file = $project->files()->create([
                    'uploaded_by' => $user->id,
                    'name' => $name,
                    'extension' => $extension,
                    'kind' => $kind,
                    'size' => $size,
                    'path' => $path,
                    'status' => ProjectFileStatus::Processing,
                ]);
            } catch (Throwable $exception) {
                // No record, no file: never leave an orphan on the disk.
                Storage::disk($disk)->delete($path);

                throw $exception;
            }

            ExtractProjectFileJob::dispatch($file->id);

            return $file;
        });
    }
}
