<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Actions\Projects\Data\AddProjectDataSource;
use App\Actions\Projects\Data\RemoveProjectDataSource;
use App\Data\HouseData\DataSourceOptionData;
use App\Enums\GrantableKind;
use App\Exceptions\HouseData\DataSourceAccessMismatch;
use App\Exceptions\HouseData\DataSourceUnavailable;
use App\Livewire\Projects\DataAccess;
use App\Livewire\Projects\DataRequest;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Queries\HouseData\ProjectDataOptionsQuery;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;

/**
 * The project's company data and the owner's choices about it (ADR 0020), shared by "Dados da empresa"
 * and the chat composer's "+" menu. Needs $project and AuthorizesProject.
 */
trait ChoosesProjectData
{
    #[Computed]
    public function canChooseData(): bool
    {
        return Auth::user()->can('chooseData', $this->project);
    }

    /**
     * @return array{available: list<DataSourceOptionData>, free: list<DataSourceOptionData>, restricted: list<DataSourceOptionData>}
     */
    #[Computed]
    public function companyData(): array
    {
        return app(ProjectDataOptionsQuery::class)->handle($this->project->owner, $this->project);
    }

    /** Only re-renders: computed values last one request, so the next render reads them again. */
    #[On(DataRequest::CHANGED)]
    public function refreshCompanyData(): void {}

    public function addDataSource(string $type, int $id, AddProjectDataSource $add): void
    {
        $source = $this->chosenDataSource($type, $id);

        if ($source === null) {
            return;
        }

        try {
            $add->handle($this->project, $source);
        } catch (DataSourceUnavailable|DataSourceAccessMismatch) {
            Flux::toast('Esse dado não pode ser adicionado agora.', variant: 'danger');

            return;
        }

        Flux::toast("{$source->label} disponível neste projeto.");
        $this->dispatch(DataRequest::CHANGED);
    }

    public function removeDataSource(string $type, int $id, RemoveProjectDataSource $remove): void
    {
        $source = $this->chosenDataSource($type, $id);

        if ($source === null) {
            return;
        }

        $remove->handle($this->project, $source);

        Flux::toast("{$source->label} saiu deste projeto.");
        $this->dispatch(DataRequest::CHANGED);
    }

    /**
     * The source an owner's action is about, or null after telling them why not.
     */
    private function chosenDataSource(string $type, int $id): Dataset|NamedQuery|null
    {
        if (! $this->allowed('chooseData', DataAccess::ONLY_OWNER)) {
            return null;
        }

        $source = GrantableKind::tryFrom($type)?->modelClass()::query()->find($id);

        if ($source === null) {
            Flux::toast('Esse dado não existe mais.', variant: 'danger');
        }

        return $source;
    }
}
