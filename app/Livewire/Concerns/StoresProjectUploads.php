<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Actions\Files\StoreProjectFile;
use App\Exceptions\Files\FileContentMismatch;
use App\Exceptions\Files\FilesException;
use App\Exceptions\Files\ProjectStorageFull;
use App\Models\Project;
use Flux\Flux;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;

/**
 * Keeps the files picked in a Livewire component as project files, telling the person what went
 * wrong with each one (shared by the Arquivos panel and the chat attachments).
 */
trait StoresProjectUploads
{
    /**
     * @param  list<UploadedFile>  $uploads
     * @return list<int> ids of the files kept
     */
    private function storeUploads(Project $project, array $uploads): array
    {
        $kept = [];

        foreach ($uploads as $upload) {
            try {
                $kept[] = app(StoreProjectFile::class)->handle($project, Auth::user(), $upload)->id;
            } catch (ProjectStorageFull) {
                Flux::toast('O projeto não tem mais espaço para arquivos (limite de '.config('promobuilder.files.max_project_mb').' MB). Apague algum na aba Arquivos.', variant: 'danger');
            } catch (FileContentMismatch) {
                Flux::toast("O conteúdo de {$upload->getClientOriginalName()} não corresponde à extensão do arquivo.", variant: 'danger');
            } catch (FilesException) {
                Flux::toast("Não foi possível guardar {$upload->getClientOriginalName()}.", variant: 'danger');
            }
        }

        if ($kept !== []) {
            $this->dispatch('project-files::changed');
        }

        return $kept;
    }
}
