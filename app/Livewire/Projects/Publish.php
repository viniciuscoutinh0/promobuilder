<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Publishing\PublishVersion;
use App\Actions\Publishing\RollbackPublication;
use App\Actions\Publishing\UnpublishApp;
use App\Actions\Publishing\UpdateAppAccess;
use App\Enums\AppAccess;
use App\Enums\HostKind;
use App\Enums\PublicationChange;
use App\Exceptions\Publishing\BuildNotPublishable;
use App\Exceptions\Publishing\NothingToRollBack;
use App\Exceptions\Publishing\ProductionMigrationFailed;
use App\Exceptions\Publishing\PublishNeedsConfirmation;
use App\Livewire\Concerns\AuthorizesProject;
use App\Livewire\Forms\AppAccessForm;
use App\Models\Group;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use App\Queries\Publishing\RollbackTargetQuery;
use Flux\Flux;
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
    use AuthorizesProject;

    private const string DENIED = 'Você não tem permissão para isso.';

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

    /** What the confirmation repeats. */
    #[Locked]
    public ?PublicationChange $confirming = null;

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
            ->built()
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
        return HostKind::App->origin($this->project);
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
        if (! $this->allowed('publish', self::DENIED)) {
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
            $this->askConfirmation(PublicationChange::Publish, $exception);

            return;
        } catch (BuildNotPublishable) {
            $this->closeConfirmation();
            Flux::toast('Só versões com build concluído podem ser publicadas.', variant: 'danger');

            return;
        } catch (ProductionMigrationFailed $exception) {
            $this->refuseMigration($exception);

            return;
        }

        $this->closeConfirmation();

        $this->forgetPublication();
        Flux::toast("Versão {$version->number} publicada.");
    }

    public function rollback(RollbackPublication $rollback, bool $confirmed = false): void
    {
        if (! $this->allowed('publish', self::DENIED)) {
            return;
        }

        try {
            $rollback->handle($this->project, Auth::user(), $confirmed ? $this->pendingDrops : []);
        } catch (PublishNeedsConfirmation $exception) {
            $this->askConfirmation(PublicationChange::Rollback, $exception);

            return;
        } catch (NothingToRollBack) {
            Flux::toast('Não há versão publicada anterior.', variant: 'warning');

            return;
        } catch (ProductionMigrationFailed $exception) {
            $this->refuseMigration($exception);

            return;
        }

        $this->closeConfirmation();

        $this->forgetPublication();
        Flux::toast("Produção voltou para a versão {$this->publishedVersion?->number}.");
    }

    public function unpublish(UnpublishApp $unpublish): void
    {
        if (! $this->allowed('publish', self::DENIED)) {
            return;
        }

        $unpublish->handle($this->project, Auth::user());

        $this->forgetPublication();
        Flux::toast('App tirado do ar.');
    }

    public function saveAccess(UpdateAppAccess $update): void
    {
        if (! $this->allowed('manageAppAccess', self::DENIED)) {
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

    /**
     * Repeats the change waiting for confirmation, with the statements the publisher saw.
     */
    public function confirm(): void
    {
        match ($this->confirming) {
            PublicationChange::Publish => $this->publish(app(PublishVersion::class), confirmed: true),
            PublicationChange::Rollback => $this->rollback(app(RollbackPublication::class), confirmed: true),
            null => null,
        };
    }

    private function askConfirmation(PublicationChange $change, PublishNeedsConfirmation $exception): void
    {
        $this->confirming = $change;
        $this->pendingDrops = $exception->statements;
    }

    private function refuseMigration(ProductionMigrationFailed $exception): void
    {
        $this->closeConfirmation();
        Flux::toast('O banco de produção não aceitou as migrations desta versão: '.Str::limit($exception->getMessage(), 300), variant: 'danger');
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
