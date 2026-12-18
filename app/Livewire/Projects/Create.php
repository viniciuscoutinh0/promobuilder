<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Projects\StartProjectFromPrompt;
use App\Data\Chat\ChatRequestData;
use App\Data\HouseData\DataSourceOptionData;
use App\Enums\GrantableKind;
use App\Enums\ProjectKind;
use App\Exceptions\Chat\NakanosExhausted;
use App\Exceptions\Skills\SkillNotAvailable;
use App\Exceptions\Skills\TooManyMessageSkills;
use App\Livewire\Concerns\TagsSkills;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\Project;
use App\Queries\HouseData\ProjectDataOptionsQuery;
use App\Rules\ProjectFileUpload;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Title('Novo projeto')]
final class Create extends Component
{
    use TagsSkills;
    use WithFileUploads;

    #[Validate('required|string|max:'.ChatRequestData::MAX_TEXT)]
    public string $prompt = '';

    /**
     * Files just picked or pasted; once valid they join $attachments (an upload replaces this list).
     *
     * @var list<TemporaryUploadedFile>
     */
    public array $pendingUploads = [];

    /**
     * Files attached before the project exists: kept as project files when it is created.
     *
     * @var list<TemporaryUploadedFile>
     */
    public array $attachments = [];

    /**
     * Free company data picked before the project exists ("dataset:1"), added once it is created (ADR 0020).
     *
     * @var list<string>
     */
    public array $dataSourceKeys = [];

    /**
     * The first request of a new project starts in the planning mode (docs/design.md, "Entrevista e spec").
     */
    public bool $planMode = true;

    /**
     * App or presentation, fixed once the project exists (ADR 0014). A string, so a tampered value
     * fails validation instead of the enum cast.
     */
    public string $kind = ProjectKind::App->value;

    /**
     * Public id of the app a new presentation reads its data from ("Criar apresentação" on the
     * app's card, ADR 0025). Only an app the person edits counts.
     */
    #[Url]
    public string $from = '';

    public function mount(): void
    {
        if ($this->sourceApp instanceof Project) {
            $this->kind = ProjectKind::Deck->value;
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return ['kind' => ['required', Rule::enum(ProjectKind::class)]];
    }

    #[Computed]
    public function canCreate(): bool
    {
        return Auth::user()->can('create', Project::class);
    }

    #[Computed]
    public function sourceApp(): ?Project
    {
        $app = $this->from === '' ? null : Project::query()->where('public_id', $this->from)->where('kind', ProjectKind::App)->first();

        return $app !== null && Auth::user()->can('update', $app) ? $app : null;
    }

    public function forgetSourceApp(): void
    {
        $this->from = '';
        unset($this->sourceApp);
    }

    #[Computed]
    public function firstName(): string
    {
        return (string) str(Auth::user()->name)->before(' ');
    }

    /**
     * @return array{available: list<DataSourceOptionData>, free: list<DataSourceOptionData>, restricted: list<DataSourceOptionData>}
     */
    #[Computed]
    public function companyData(): array
    {
        return app(ProjectDataOptionsQuery::class)->handle(Auth::user());
    }

    /**
     * @return list<DataSourceOptionData>
     */
    #[Computed]
    public function taggedDataSources(): array
    {
        return array_values(array_filter($this->companyData['free'], fn (DataSourceOptionData $option): bool => in_array($option->kind->value.':'.$option->source->id, $this->dataSourceKeys, true)));
    }

    /** Only re-renders: computed values last one request, so the next render reads them again. */
    #[On(DataRequest::CHANGED)]
    public function refreshCompanyData(): void {}

    /**
     * Tags a free source for the new project, or takes the tag off.
     */
    public function tagDataSource(string $type, int $id): void
    {
        $key = $type.':'.$id;

        $this->dataSourceKeys = in_array($key, $this->dataSourceKeys, true)
            ? array_values(array_diff($this->dataSourceKeys, [$key]))
            : [...$this->dataSourceKeys, $key];
    }

    public function updatedPendingUploads(): void
    {
        $this->authorize('create', Project::class);
        $this->validate(['pendingUploads.*' => ProjectFileUpload::rules()]);

        $this->attachments = [...$this->attachments, ...$this->pendingUploads];
        $this->pendingUploads = [];
    }

    public function detach(int $index): void
    {
        $this->authorize('create', Project::class);
        unset($this->attachments[$index]);
        $this->attachments = array_values($this->attachments);
    }

    public function create(): void
    {
        try {
            $this->authorize('create', Project::class);
        } catch (AuthorizationException) {
            Flux::toast('Você ainda não tem permissão para criar projetos. Peça ao administrador.', variant: 'danger');

            return;
        }

        $this->prompt = trim($this->prompt);
        $this->validate();

        $kind = ProjectKind::from($this->kind);
        // sourceApp is already authorized: only an app the person may update, read in this request.
        $sourceApp = $kind === ProjectKind::Deck ? $this->sourceApp : null;

        try {
            $started = app(StartProjectFromPrompt::class)->handle(Auth::user(), $kind, $this->prompt, $this->planMode, $this->attachments, $this->skillIds, $this->taggedSources(), $sourceApp);
        } catch (NakanosExhausted $exception) {
            $this->addError('prompt', $exception->notice());

            return;
        } catch (SkillNotAvailable|TooManyMessageSkills) {
            $this->forgetUnavailableSkills();

            return;
        }

        foreach ($started->refusals as $refusal) {
            Flux::toast($refusal, variant: 'warning');
        }

        if (! $started->queued) {
            Flux::toast('Projeto criado, mas o pedido não foi enviado: '.$started->notQueuedNotice, variant: 'warning');
        }

        $this->redirectRoute('projects.show', $started->project, navigate: true);
    }

    /**
     * Every source tagged that still exists, even one restricted since: StartProjectFromPrompt says
     * which did not make it into the project.
     *
     * @return list<Dataset|NamedQuery>
     */
    private function taggedSources(): array
    {
        $sources = [];

        foreach ($this->dataSourceKeys as $key) {
            [$type, $id] = explode(':', $key) + [1 => '0'];
            $source = GrantableKind::tryFrom($type)?->modelClass()::query()->find((int) $id);

            if ($source === null) {
                Flux::toast('Um dado escolhido foi removido e não entrou no projeto.', variant: 'warning');

                continue;
            }

            $sources[] = $source;
        }

        return $sources;
    }

    private function skillPickerProject(): null
    {
        return null;
    }

    private function skillPickerKind(): ProjectKind
    {
        return $this->selectedKind();
    }

    private function selectedKind(): ProjectKind
    {
        return ProjectKind::tryFrom($this->kind) ?? ProjectKind::App;
    }

    public function render(): View
    {
        $kind = $this->selectedKind();

        return view('livewire.projects.create', [
            'kinds' => ProjectKind::cases(),
            'suggestions' => $kind->suggestions(),
            // Starts from the app the person came from, so they do not restate it (Tesler's Law).
            'placeholder' => $this->sourceApp instanceof Project && $kind === ProjectKind::Deck
                ? "Que apresentação fazer com os dados de {$this->sourceApp->name}? Ex.: resultado do mês para a diretoria"
                : $kind->promptPlaceholder(),
        ]);
    }
}
