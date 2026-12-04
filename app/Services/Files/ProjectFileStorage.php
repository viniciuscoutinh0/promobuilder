<?php

declare(strict_types=1);

namespace App\Services\Files;

use App\Enums\FileType;
use App\Models\Project;
use App\Models\ProjectFile;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Where the originals of project files live (docs/design.md, "Arquivos do projeto"): a local disk
 * outside the project's git, one folder per project. A ProjectFile's `path` is relative to this disk.
 */
final readonly class ProjectFileStorage
{
    /**
     * The disk's name, for code that hands the file to a library by disk and path (model attachments).
     */
    public function diskName(): string
    {
        return (string) config('promobuilder.files.disk');
    }

    /**
     * @return string the path of the stored original, under a fresh name
     */
    public function store(Project $project, UploadedFile $upload, FileType $type): string
    {
        return (string) $upload->storeAs(
            config('promobuilder.files.directory').'/'.$project->id,
            Str::lower((string) Str::ulid()).'.'.$type->value,
            $this->diskName(),
        );
    }

    public function delete(string $path): void
    {
        $this->disk()->delete($path);
    }

    /**
     * The original's absolute path, for readers that need a local file.
     */
    public function localPath(string $path): string
    {
        return $this->disk()->path($path);
    }

    public function exists(ProjectFile $file): bool
    {
        return $this->disk()->exists($file->path);
    }

    public function download(ProjectFile $file): StreamedResponse
    {
        return $this->disk()->download($file->path, $file->name);
    }

    private function disk(): FilesystemAdapter
    {
        return Storage::disk($this->diskName());
    }
}
