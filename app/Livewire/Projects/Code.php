<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Code\SaveFileEdit;
use App\Exceptions\Chat\GenerationInProgress;
use App\Exceptions\Workspace\WorkspaceException;
use App\Models\Project;
use App\Services\Workspace\ProjectWorkspace;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * File tree and Monaco editor. File contents travel in browser events, never in component state.
 */
final class Code extends Component
{
    #[Locked]
    public Project $project;

    public ?string $path = null;

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->project = $project;
    }

    /**
     * Livewire updates skip the route middleware: re-check on every request.
     */
    public function hydrate(): void
    {
        $this->authorize('view', $this->project);
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function files(): array
    {
        $files = app(ProjectWorkspace::class)->listFiles($this->project);
        sort($files);

        return $files;
    }

    /**
     * The files chunked by folder, root files first, so the list shows short names under a folder heading.
     *
     * @return array<string, list<string>>
     */
    #[Computed]
    public function folders(): array
    {
        $folders = [];

        foreach ($this->files as $file) {
            $folder = str_contains($file, '/') ? dirname($file) : '';
            $folders[$folder][] = $file;
        }

        uksort($folders, fn (string $a, string $b): int => [$a !== '', $a] <=> [$b !== '', $b]);

        return $folders;
    }

    #[Computed]
    public function canEdit(): bool
    {
        return Auth::user()->can('update', $this->project);
    }

    public function open(string $path): void
    {
        $workspace = app(ProjectWorkspace::class);

        try {
            $content = $workspace->readFile($this->project, $path);
        } catch (WorkspaceException) {
            Flux::toast('Arquivo não encontrado.', variant: 'danger');

            return;
        }

        // Binary files (template images) cannot travel in the JSON of a Livewire response.
        if (! mb_check_encoding($content, 'UTF-8')) {
            Flux::toast('Este arquivo é binário (imagem ou outro) e não abre no editor.', variant: 'warning');

            return;
        }

        if (strlen($content) > (int) config('promobuilder.max_file_bytes')) {
            Flux::toast('Arquivo grande demais para o editor.', variant: 'warning');

            return;
        }

        $this->path = $path;

        $this->dispatch('code-open',
            path: $path,
            content: $content,
            language: $this->language($path),
            read_only: ! $this->canEdit || $workspace->isProtected($path),
        );
    }

    public function save(string $path, string $content): void
    {
        try {
            $this->authorize('update', $this->project);
        } catch (AuthorizationException) {
            Flux::toast('Você só pode visualizar este projeto.', variant: 'danger');

            return;
        }

        try {
            $version = app(SaveFileEdit::class)->handle($this->project, Auth::user(), $path, $content);
        } catch (GenerationInProgress) {
            Flux::toast('Aguarde a IA terminar antes de salvar.', variant: 'warning');

            return;
        } catch (WorkspaceException) {
            Flux::toast('Este arquivo não pode ser alterado.', variant: 'danger');

            return;
        }

        unset($this->files);
        $this->dispatch('code-saved', path: $path);
        Flux::toast($version === null ? 'Nada mudou.' : "Salvo como versão {$version->number}.");
    }

    #[On('echo-private:projects.{project.id},.version.updated')]
    public function refreshFiles(): void
    {
        unset($this->files);
    }

    public function render(): View
    {
        return view('livewire.projects.code');
    }

    private function language(string $path): string
    {
        return match (pathinfo($path, PATHINFO_EXTENSION)) {
            'ts', 'tsx' => 'typescript',
            'js', 'jsx', 'mjs' => 'javascript',
            'json' => 'json',
            'css' => 'css',
            'html' => 'html',
            'md' => 'markdown',
            default => 'plaintext',
        };
    }
}
