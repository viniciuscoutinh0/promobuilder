<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Actions\Files\StoreProjectUploads;
use App\Models\Project;
use Flux\Flux;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;

/**
 * Keeps the files picked in a Livewire component as project files and toasts each refusal
 * (shared by the Arquivos panel and the chat attachments).
 */
trait StoresProjectUploads
{
    /**
     * @param  list<UploadedFile>  $uploads
     * @return list<int> ids of the files kept
     */
    private function storeUploads(Project $project, array $uploads): array
    {
        $stored = app(StoreProjectUploads::class)->handle($project, Auth::user(), $uploads);

        foreach ($stored->refusals as $refusal) {
            Flux::toast($refusal, variant: 'danger');
        }

        if ($stored->files !== []) {
            $this->dispatch('project-files::changed');
        }

        return $stored->ids();
    }
}
