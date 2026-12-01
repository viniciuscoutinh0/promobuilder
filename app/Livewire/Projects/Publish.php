<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Publishing\PublishVersion;
use App\Actions\Publishing\RollbackPublication;
use App\Actions\Publishing\UnpublishApp;
use App\Actions\Publishing\UpdateAppAccess;
use App\Enums\AppAccess;
use App\Enums\BuildStatus;
use App\Exceptions\Publishing\NothingToRollBack;
use App\Exceptions\Publishing\PublishNeedsConfirmation;
use App\Exceptions\Publishing\VersionNotPublishable;
use App\Livewire\Forms\AppAccessForm;
use App\Models\Group;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use App\Queries\Publishing\RollbackTargetQuery;
use App\Services\Publishing\AppUrl;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Publicar" of a project: which version production serves, rollback, and who opens the app.
 */
final class Publish extends Component
{
    #[Locked]
    public Project $project;

    public ?int $versionId = null;

    public AppAccessForm $form;

    /**
     * The people and group pickers (every user) load only after the modal was opened once.
     */
    public bool $opened = false;

    /**
     * Statements that remove production data, waiting for the publisher's confirmation.
     *
     * @var list<string>
     */
    #[Locked]
    public array $pendingDrops = [];

    /** "publish" or "rollback": what the confirmation repeats. */
    #[Locked]
    public ?string $confirming = null;

    /**
     * Livewire updates skip mount(): re-check access on every later request.
     */
    public function hydrate(): void
    {
        $this->authorize('view', $this->project);
    }

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->project = $project;
    }

    #[Computed]
    public function publishedVersion(): ?Version
    {
        return $this->project->publishedVersion()->first(['id', 'number', 'summary', 'source']);
    }

    /**
     * @return Collection<int, Version>
     */
    #[Computed]
    public function publishableVersions(): Collection
    {
        return $this->project->versions()
            ->where('build_status', BuildStatus::Succeeded->value)
            ->latest('number')
            ->limit(50)
            ->get(['id', 'number', 'summary', 'source']);
    }

    #[Computed]
    public function rollbackTarget(): ?Version
    {
        return app(RollbackTargetQuery::class)->handle($this->project);
    }

    #[Computed]
    public function appUrl(): string
    {
        return app(AppUrl::class)->base($this->project);
    }

    #[Computed]
    public function canPublish(): bool
    {
        return Auth::user()->can('publish', $this->project);
    }

    #[Computed]
    public function canManageAccess(): bool
    {
        return Auth::user()->can('manageAppAccess', $this->project);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function users(): Collection
    {
        if (! $this->opened || ! $this->canManageAccess) {
            return new Collection;
        }

        return User::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'email']);
    }

    /**
     * @return Collection<int, Group>
     */
    #[Computed]
    public function groups(): Collection
    {
        if (! $this->opened || ! $this->canManageAccess) {
            return new Collection;
        }

        return Group::query()->orderBy('name')->get(['id', 'name']);
    }

    public function open(): void
    {
        $this->project->refresh();
        $this->versionId = $this->publishableVersions->first()?->id;
        $this->form->fillFrom($this->project, $this->canManageAccess);
        $this->resetValidation();
        $this->opened = true;
        $this->forgetPublication();
        Flux::modal('publish')->show();
    }

    public function publish(PublishVersion $publish, bool $confirmed = false): void
    {
        if (! $this->allowed('publish')) {
            return;
        }

        $version = $this->project->versions()->find($this->versionId);

        if ($version === null) {
            Flux::toast('Escolha uma versão para publicar.', variant: 'warning');

            return;
        }

        try {
            $publish->handle($version, Auth::user(), $confirmed ? $this->pendingDrops : []);
        } catch (PublishNeedsConfirmation $exception) {
            $this->askConfirmation('publish', $exception);

            return;
        } catch (VersionNotPublishable $exception) {
            $this->closeConfirmation();
            Flux::toast($version->build_status === BuildStatus::Succeeded
                ? 'O banco de produção não aceitou as migrations desta versão: '.Str::limit($exception->getMessage(), 300)
                : 'Só versões com build concluído podem ser publicadas.', variant: 'danger');

            return;
        }

        $this->closeConfirmation();

        $this->forgetPublication();
        Flux::toast("Versão {$version->number} publicada.");
    }

    public function rollback(RollbackPublication $rollback, bool $confirmed = false): void
    {
        if (! $this->allowed('publish')) {
            return;
        }

        try {
            $deployment = $rollback->handle($this->project, Auth::user(), $confirmed ? $this->pendingDrops : []);
        } catch (PublishNeedsConfirmation $exception) {
            $this->askConfirmation('rollback', $exception);

            return;
        } catch (NothingToRollBack) {
            Flux::toast('Não há versão publicada anterior.', variant: 'warning');

            return;
        }

        $this->forgetPublication();
        Flux::toast('Produção voltou para a versão '.$this->project->versions()->whereKey($deployment->version_id)->value('number').'.');
    }

    public function unpublish(UnpublishApp $unpublish): void
    {
        if (! $this->allowed('publish')) {
            return;
        }

        $unpublish->handle($this->project, Auth::user());

        $this->forgetPublication();
        Flux::toast('App tirado do ar.');
    }

    public function saveAccess(UpdateAppAccess $update): void
    {
        if (! $this->allowed('manageAppAccess')) {
            return;
        }

        $this->form->validate();

        $update->handle(
            $this->project,
            AppAccess::from($this->form->access),
            array_values(array_map('intval', $this->form->user_ids)),
            array_values(array_map('intval', $this->form->group_ids)),
        );

        Flux::toast('Acesso ao app salvo.');
    }

    public function render(): View
    {
        return view('livewire.projects.publish');
    }

    private function allowed(string $ability): bool
    {
        try {
            $this->authorize($ability, $this->project);
        } catch (AuthorizationException) {
            Flux::toast('Você não tem permissão para isso.', variant: 'danger');

            return false;
        }

        return true;
    }

    private function askConfirmation(string $action, PublishNeedsConfirmation $exception): void
    {
        $this->confirming = $action;
        $this->pendingDrops = $exception->statements;
    }

    public function closeConfirmation(): void
    {
        $this->confirming = null;
        $this->pendingDrops = [];
    }

    private function forgetPublication(): void
    {
        $this->project->refresh();
        unset($this->publishedVersion, $this->publishableVersions, $this->rollbackTarget);
    }
}
