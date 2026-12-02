<?php

declare(strict_types=1);

namespace App\Actions\Files;

use App\Enums\FileKind;
use App\Enums\ProjectFileStatus;
use App\Exceptions\Files\FileTypeNotAllowed;
use App\Exceptions\Files\ProjectStorageFull;
use App\Jobs\ExtractProjectFileJob;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Keeps a file uploaded to a project (docs/design.md, "Arquivos do projeto"). The original goes to
 * the files disk, outside the project's git; the record says what it is and who sent it.
 */
final readonly class StoreProjectFile
{
    /**
     * @throws FileTypeNotAllowed
     * @throws ProjectStorageFull
     */
    public function handle(Project $project, User $user, UploadedFile $upload): ProjectFile
    {
        $name = Str::limit($upload->getClientOriginalName(), 250, '');
        $extension = strtolower($upload->getClientOriginalExtension());
        $kind = FileKind::fromExtension($extension) ?? throw FileTypeNotAllowed::for($name);
        $size = (int) $upload->getSize();

        return DB::transaction(function () use ($project, $user, $upload, $name, $extension, $kind, $size): ProjectFile {
            // Locked so two uploads at once cannot both fit in the room left.
            Project::query()->whereKey($project->id)->lockForUpdate()->first(['id']);

            $used = (int) $project->files()->sum('size');

            if ($used + $size > (int) config('promobuilder.files.max_project_mb') * 1024 * 1024) {
                throw ProjectStorageFull::for($project);
            }

            $path = $upload->storeAs(
                config('promobuilder.files.directory').'/'.$project->id,
                Str::lower((string) Str::ulid()).'.'.$extension,
                config('promobuilder.files.disk'),
            );

            $file = $project->files()->create([
                'uploaded_by' => $user->id,
                'name' => $name,
                'extension' => $extension,
                'kind' => $kind,
                'size' => $size,
                'path' => $path,
                'status' => ProjectFileStatus::Processing,
            ]);

            ExtractProjectFileJob::dispatch($file->id)->afterCommit();

            return $file;
        });
    }
}
