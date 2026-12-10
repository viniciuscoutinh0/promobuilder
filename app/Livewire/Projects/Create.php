<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Projects\StartProjectFromPrompt;
use App\Data\Chat\ChatRequestData;
use App\Enums\ProjectKind;
use App\Exceptions\Chat\NakanosExhausted;
use App\Exceptions\Skills\SkillNotAvailable;
use App\Exceptions\Skills\TooManyMessageSkills;
use App\Livewire\Concerns\TagsSkills;
use App\Models\Project;
use App\Rules\ProjectFileUpload;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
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
     * The first request of a new project starts in the planning mode (docs/design.md, "Entrevista e spec").
     */
    public bool $planMode = true;

    /**
     * App or presentation, fixed once the project exists (ADR 0014). A string, so a tampered value
     * fails validation instead of the enum cast.
     */
    public string $kind = ProjectKind::App->value;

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
    public function firstName(): string
    {
        return (string) str(Auth::user()->name)->before(' ');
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

        try {
            $started = app(StartProjectFromPrompt::class)->handle(Auth::user(), ProjectKind::from($this->kind), $this->prompt, $this->planMode, $this->attachments, $this->skillIds);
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
            'placeholder' => $kind->promptPlaceholder(),
        ]);
    }
}
