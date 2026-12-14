<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Projects\Data\AddProjectDataSource;
use App\Actions\Projects\Data\RemoveProjectDataSource;
use App\Actions\Projects\Data\RequestDataAccess;
use App\Data\HouseData\DataSourceOptionData;
use App\Enums\GrantableKind;
use App\Enums\GrantStatus;
use App\Exceptions\HouseData\DataSourceAccessMismatch;
use App\Exceptions\HouseData\DataSourceUnavailable;
use App\Livewire\Concerns\AuthorizesProject;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\Project;
use App\Models\User;
use App\Queries\HouseData\ProjectDataOptionsQuery;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;

final class DataAccess extends Component
{
    use AuthorizesProject;

    public const string ONLY_OWNER = 'Só o dono do projeto escolhe os dados do app.';

    /** Name of this Mais section and of the menu items that open it; the agent sends people to it by this name. */
    public const string TITLE = 'Dados da empresa';

    #[Locked]
    public Project $project;

    #[Locked]
    public ?string $requestType = null;

    #[Locked]
    public ?int $requestId = null;

    #[Validate('required|string|min:5|max:1000')]
    public string $reason = '';

    public function mount(Project $project): void
    {
        $this->project = $project;
        $this->authorize('view', $project);
    }

    #[Computed]
    public function canChoose(): bool
    {
        /** @var User $user */
        $user = auth()->user();

        return $user->can('chooseData', $this->project);
    }

    /**
     * @return array{available: list<DataSourceOptionData>, free: list<DataSourceOptionData>, restricted: list<DataSourceOptionData>}
     */
    #[Computed]
    public function options(): array
    {
        return app(ProjectDataOptionsQuery::class)->handle($this->project);
    }

    public function add(string $type, int $id, AddProjectDataSource $add): void
    {
        $source = $this->chosen($type, $id);

        if ($source === null) {
            return;
        }

        try {
            $add->handle($this->project, $source);
        } catch (DataSourceUnavailable|DataSourceAccessMismatch) {
            Flux::toast('Esse dado não pode ser adicionado agora.', variant: 'danger');

            return;
        }

        unset($this->options);
        Flux::toast("{$source->label} disponível neste projeto.");
    }

    public function remove(string $type, int $id, RemoveProjectDataSource $remove): void
    {
        $source = $this->chosen($type, $id);

        if ($source === null) {
            return;
        }

        $remove->handle($this->project, $source);

        unset($this->options);
        Flux::toast("{$source->label} saiu deste projeto.");
    }

    public function startRequest(string $type, int $id): void
    {
        if (! $this->allowed('chooseData', self::ONLY_OWNER)) {
            return;
        }

        $this->requestType = GrantableKind::tryFrom($type)?->value;
        $this->requestId = $id;
        $this->reason = '';
        $this->resetValidation();
        Flux::modal('data-request')->show();
    }

    public function request(RequestDataAccess $requestAccess): void
    {
        $this->validate();

        $source = $this->chosen((string) $this->requestType, (int) $this->requestId);

        if ($source === null) {
            return;
        }

        try {
            $grant = $requestAccess->handle($this->project->owner, $source, $this->reason);
        } catch (DataSourceUnavailable|DataSourceAccessMismatch) {
            Flux::toast('Esse dado não pode ser pedido agora.', variant: 'danger');

            return;
        }

        unset($this->options);
        $this->reset('reason', 'requestType', 'requestId');
        Flux::modal('data-request')->close();
        Flux::toast($grant->status === GrantStatus::Approved ? 'Esse dado já está liberado.' : 'Pedido enviado ao admin.');
    }

    public function render(): View
    {
        return view('livewire.projects.data-access');
    }

    /**
     * The source an owner's action is about, or null after telling them why not.
     */
    private function chosen(string $type, int $id): Dataset|NamedQuery|null
    {
        if (! $this->allowed('chooseData', self::ONLY_OWNER)) {
            return null;
        }

        $source = GrantableKind::tryFrom($type)?->modelClass()::query()->find($id);

        if ($source === null) {
            Flux::toast('Esse dado não existe mais.', variant: 'danger');
        }

        return $source;
    }
}
