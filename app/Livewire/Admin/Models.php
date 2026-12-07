<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Actions\Admin\Ai\AssignAgentModel;
use App\Actions\Admin\Ai\DeleteAiModel;
use App\Actions\Admin\Ai\DeleteAiProvider;
use App\Actions\Admin\Ai\SaveAiModel;
use App\Actions\Admin\Ai\SaveAiProvider;
use App\Enums\AgentModelRole;
use App\Enums\AiDriver;
use App\Exceptions\Ai\AiModelCheckFailed;
use App\Exceptions\Ai\AiModelInUse;
use App\Exceptions\Ai\AiProviderInUse;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Livewire\Forms\AiModelForm;
use App\Livewire\Forms\AiProviderForm;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiSettings;
use App\Services\Ai\ModelCheck;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * AI providers, their models and prices, and which model the agent uses (ADR 0009).
 */
#[Title('Modelos de IA')]
final class Models extends Component
{
    use AuthorizesAdmin;

    public AiProviderForm $providerForm;

    public AiModelForm $modelForm;

    /** @var array<string, int|null> Model id per AgentModelRole value. */
    public array $usage = [];

    public function mount(): void
    {
        $this->fillUsage();
    }

    /**
     * @return Collection<int, AiProvider>
     */
    #[Computed]
    public function providers(): Collection
    {
        return AiProvider::query()->withCount('models')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, AiModel>
     */
    #[Computed]
    public function models(): Collection
    {
        return AiModel::query()->with('provider:id,name')->orderBy('ai_provider_id')->orderBy('name')->get();
    }

    /**
     * @return list<int>
     */
    #[Computed]
    public function inUse(): array
    {
        return AiSettings::current()->modelIds();
    }

    public function createProvider(): void
    {
        $this->providerForm->reset();
        $this->resetValidation();
        Flux::modal('ai-provider-form')->show();
    }

    public function editProvider(int $id): void
    {
        $this->resetValidation();
        $this->providerForm->fillFrom(AiProvider::query()->findOrFail($id));
        Flux::modal('ai-provider-form')->show();
    }

    public function saveProvider(SaveAiProvider $save): void
    {
        $provider = $this->providerForm->providerId === null ? null : AiProvider::query()->findOrFail($this->providerForm->providerId);

        try {
            $data = $this->providerForm->toData();
        } finally {
            // Not echoed back in the component snapshot: a failed save asks for it again.
            $this->providerForm->api_key = '';
        }

        try {
            $save->handle($provider, $data, Auth::user());
        } catch (AiModelCheckFailed $exception) {
            $this->checkFailed($exception, $data->name);

            return;
        }

        $this->providerForm->reset();
        unset($this->providers, $this->models);
        Flux::modal('ai-provider-form')->close();
        Flux::toast('Provedor salvo.');
    }

    public function deleteProvider(int $id, DeleteAiProvider $delete): void
    {
        $provider = AiProvider::query()->findOrFail($id);

        try {
            $delete->handle($provider);
        } catch (AiProviderInUse) {
            Flux::toast('Um modelo deste provedor está em uso. Troque o modelo em uso antes de excluir.', heading: $provider->name, variant: 'warning');

            return;
        }

        unset($this->providers, $this->models);
        Flux::toast('Provedor excluído.');
    }

    public function createModel(): void
    {
        $this->modelForm->reset();
        $this->modelForm->ai_provider_id = $this->providers->first()?->id;
        $this->resetValidation();
        Flux::modal('ai-model-form')->show();
    }

    public function editModel(int $id): void
    {
        $this->resetValidation();
        $this->modelForm->fillFrom(AiModel::query()->findOrFail($id));
        Flux::modal('ai-model-form')->show();
    }

    public function saveModel(SaveAiModel $save): void
    {
        $model = $this->modelForm->modelId === null ? null : AiModel::query()->findOrFail($this->modelForm->modelId);

        $data = $this->modelForm->toData();

        try {
            $save->handle($model, $data, Auth::user());
        } catch (AiModelCheckFailed $exception) {
            $this->checkFailed($exception, $data->name);

            return;
        }

        $this->modelForm->reset();
        unset($this->providers, $this->models);
        Flux::modal('ai-model-form')->close();
        Flux::toast('Modelo salvo.');
    }

    public function deleteModel(int $id, DeleteAiModel $delete): void
    {
        $model = AiModel::query()->findOrFail($id);

        try {
            $delete->handle($model);
        } catch (AiModelInUse) {
            Flux::toast('Este modelo está em uso. Escolha outro modelo em uso antes de excluir.', heading: $model->name, variant: 'warning');

            return;
        }

        unset($this->providers, $this->models);
        Flux::toast('Modelo excluído.');
    }

    public function testModel(int $id, ModelCheck $check): void
    {
        $model = AiModel::query()->with('provider')->findOrFail($id);

        try {
            $check->check($model);
        } catch (AiModelCheckFailed $exception) {
            report($exception);
            Flux::toast('O modelo não passou no teste. Veja o log para os detalhes.', heading: $model->name, variant: 'danger');

            return;
        }

        Flux::toast('Modelo funcionando, com chamada de ferramenta.', heading: $model->name, variant: 'success');
    }

    public function assign(string $role, AssignAgentModel $assign): void
    {
        $role = AgentModelRole::from($role);
        $this->validate([
            "usage.{$role->value}" => [$role->fallback() === null ? 'required' : 'nullable', 'integer', Rule::exists('ai_models', 'id')],
        ], attributes: ["usage.{$role->value}" => $role->label()]);

        // Livewire keeps the empty option as "": the role falls back.
        $id = $this->usage[$role->value] ?? null;
        $model = blank($id) ? null : AiModel::query()->with('provider')->findOrFail($id);

        try {
            $assign->handle($role, $model, Auth::user());
        } catch (AiModelCheckFailed $exception) {
            report($exception);
            $this->fillUsage();
            Flux::toast('O modelo não passou no teste e não foi colocado em uso. Veja o log para os detalhes.', heading: $role->label(), variant: 'danger');

            return;
        }

        unset($this->inUse);
        Flux::toast('Modelo em uso atualizado.', heading: $role->label(), variant: 'success');
    }

    public function render(): View
    {
        return view('livewire.admin.models', [
            'drivers' => AiDriver::cases(),
            'roles' => AgentModelRole::cases(),
        ]);
    }

    private function fillUsage(): void
    {
        $settings = AiSettings::current();

        foreach (AgentModelRole::cases() as $role) {
            $this->usage[$role->value] = $settings->modelIdFor($role);
        }
    }

    /**
     * The change was not saved: a model in use would stop answering.
     */
    private function checkFailed(AiModelCheckFailed $exception, string $heading): void
    {
        report($exception);
        Flux::toast('Um modelo em uso não passou no teste com essa mudança, que não foi salva. Veja o log para os detalhes.', heading: $heading, variant: 'danger');
    }
}
