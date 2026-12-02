<?php

declare(strict_types=1);

namespace App\Actions\Files;

use App\Data\Files\StoredUploadsData;
use App\Exceptions\Files\FileContentMismatch;
use App\Exceptions\Files\FilesException;
use App\Exceptions\Files\ProjectFilesBusy;
use App\Exceptions\Files\ProjectStorageFull;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/**
 * Keeps a batch of uploads as project files, one by one: a refused file does not stop the others,
 * and the person learns why it was refused (the Arquivos panel, the chat and the new project screen).
 */
final readonly class StoreProjectUploads
{
    public function __construct(private StoreProjectFile $storeProjectFile) {}

    /**
     * @param  list<UploadedFile>  $uploads
     */
    public function handle(Project $project, User $user, array $uploads): StoredUploadsData
    {
        $files = [];
        $refusals = [];

        foreach ($uploads as $upload) {
            try {
                $files[] = $this->storeProjectFile->handle($project, $user, $upload);
            } catch (FilesException $exception) {
                $refusals[] = $this->refusal($exception, $upload->getClientOriginalName());
            }
        }

        return new StoredUploadsData($files, $refusals);
    }

    private function refusal(FilesException $exception, string $name): string
    {
        return match (true) {
            $exception instanceof ProjectStorageFull => "{$name}: o projeto não tem mais espaço para arquivos (limite de ".config('promobuilder.files.max_project_mb').' MB). Apague algum na aba Arquivos.',
            $exception instanceof FileContentMismatch => "{$name}: o conteúdo não corresponde à extensão do arquivo.",
            $exception instanceof ProjectFilesBusy => "{$name}: outro envio está em andamento neste projeto. Tente de novo em instantes.",
            default => "Não foi possível guardar {$name}.",
        };
    }
}
