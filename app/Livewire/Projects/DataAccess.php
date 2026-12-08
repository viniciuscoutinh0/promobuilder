<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Projects\Data\RequestDataAccess;
use App\Enums\GrantableKind;
use App\Enums\GrantStatus;
use App\Exceptions\HouseData\DataSourceUnavailable;
use App\Livewire\Concerns\AuthorizesProject;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\Project;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;

final class DataAccess extends Component
{
    use AuthorizesProject;

    public const string ONLY_OWNER = 'Só o dono do projeto pode pedir acesso.';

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
    public function canRequest(): bool
    {
        /** @var User $user */
        $user = auth()->user();

        return $user->can('requestData', $this->project);
    }

    /**
     * @return Collection<int, Dataset>
     */
    #[Computed]
    public function datasets(): Collection
    {
        return Dataset::query()->available()->orderBy('label')->get(['id', 'name', 'label', 'description', 'columns']);
    }

    /**
     * @return Collection<int, NamedQuery>
     */
    #[Computed]
    public function queries(): Collection
    {
        return NamedQuery::query()->available()->orderBy('label')->get(['id', 'name', 'label', 'description', 'parameters']);
    }

    /**
     * @return array<string, GrantStatus> "dataset:1" => status
     */
    #[Computed]
    public function statuses(): array
    {
        $statuses = [];

        foreach ($this->project->dataGrants()->get(['grantable_type', 'grantable_id', 'status']) as $grant) {
            $statuses[$grant->grantable_type.':'.$grant->grantable_id] = $grant->status;
        }

        return $statuses;
    }

    public function startRequest(string $type, int $id): void
    {
        if (! $this->allowed('requestData', self::ONLY_OWNER)) {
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
        if (! $this->allowed('requestData', self::ONLY_OWNER)) {
            return;
        }

        $this->validate();

        $kind = GrantableKind::tryFrom((string) $this->requestType);
        $source = $kind === null ? null : $kind->modelClass()::query()->find($this->requestId);

        if ($source === null) {
            Flux::toast('Esse dado não existe mais.', variant: 'danger');

            return;
        }

        /** @var User $user */
        $user = auth()->user();

        try {
            $grant = $requestAccess->handle($this->project, $user, $source, $this->reason);
        } catch (DataSourceUnavailable) {
            Flux::toast('Esse dado está desativado.', variant: 'danger');

            return;
        }

        unset($this->statuses);
        $this->reset('reason', 'requestType', 'requestId');
        Flux::modal('data-request')->close();
        Flux::toast($grant->status === GrantStatus::Approved ? 'Esse dado já está liberado.' : 'Pedido enviado ao admin.');
    }

    public function render(): View
    {
        return view('livewire.projects.data-access');
    }
}
