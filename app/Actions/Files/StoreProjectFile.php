<?php

declare(strict_types=1);

namespace App\Actions\Files;

use App\Enums\FileKind;
use App\Enums\ProjectFileStatus;
use App\Exceptions\Files\FileContentMismatch;
use App\Exceptions\Files\FileTypeNotAllowed;
use App\Exceptions\Files\ProjectFilesBusy;
use App\Exceptions\Files\ProjectStorageFull;
use App\Jobs\ExtractProjectFileJob;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\User;
use App\Services\Files\FileContentCheck;
use Illuminate\Contracts\Cache\LockTimeoutException;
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
    public function __construct(private FileContentCheck $contentCheck) {}

    /**
     * @throws FileTypeNotAllowed
     * @throws FileContentMismatch
     * @throws ProjectStorageFull
     * @throws ProjectFilesBusy when another upload to the project holds the lock for too long
     */
    public function handle(Project $project, User $user, UploadedFile $upload): ProjectFile
    {
        $name = Str::limit($upload->getClientOriginalName(), 250, '');
        $extension = strtolower($upload->getClientOriginalExtension());
        $kind = FileKind::fromExtension($extension) ?? throw FileTypeNotAllowed::for($name);

        if (! $this->contentCheck->matches($upload, $extension)) {
            throw FileContentMismatch::for($name, (string) $upload->getMimeType());
        }

        // A cache lock serializes uploads to one project on every database, so two at once cannot
        // both fit in the room left (a row lock does nothing on SQLite).
        try {
            $file = Cache::lock("project-files:{$project->id}", 30)->block(10, function () use ($project, $user, $upload, $name, $extension, $kind): ProjectFile {
                $this->ensureRoom($project, (int) $upload->getSize());

                return $this->keep($project, $user, $upload, $name, $extension, $kind);
            });
        } catch (LockTimeoutException) {
            throw ProjectFilesBusy::for($project);
        }

        ExtractProjectFileJob::dispatch($file->id)->afterCommit();

        return $file;
    }

    private function ensureRoom(Project $project, int $size): void
    {
        $used = (int) $project->files()->sum('size');

        if ($used + $size > (int) config('promobuilder.files.max_project_mb') * 1024 * 1024) {
            throw ProjectStorageFull::for($project);
        }
    }

    private function keep(Project $project, User $user, UploadedFile $upload, string $name, string $extension, FileKind $kind): ProjectFile
    {
        $disk = (string) config('promobuilder.files.disk');
        $path = (string) $upload->storeAs(
            config('promobuilder.files.directory').'/'.$project->id,
            Str::lower((string) Str::ulid()).'.'.$extension,
            $disk,
        );

        try {
            return $project->files()->create([
                'uploaded_by' => $user->id,
                'name' => $name,
                'extension' => $extension,
                'kind' => $kind,
                'size' => (int) $upload->getSize(),
                'path' => $path,
                'status' => ProjectFileStatus::Processing,
            ]);
        } catch (Throwable $exception) {
            // No record, no file: never leave an orphan on the disk.
            Storage::disk($disk)->delete($path);

            throw $exception;
        }
    }
}
