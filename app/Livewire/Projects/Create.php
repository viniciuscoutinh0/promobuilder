<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Projects\StartProjectFromPrompt;
use App\Exceptions\Chat\DailyQuotaExceeded;
use App\Exceptions\Skills\SkillNotAvailable;
use App\Exceptions\Skills\TooManyMessageSkills;
use App\Livewire\Concerns\TagsSkills;
use App\Models\Project;
use App\Queries\Skills\SkillPickerQuery;
use App\Rules\ProjectFileUpload;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The start screen: one request creates the project, names it and sends the request to the agent
 * (docs/design.md, "Layout inspirado no Lovable").
 */
#[Title('Novo projeto')]
final class Create extends Component
{
    use TagsSkills;
    use WithFileUploads;

    #[Validate('required|string|max:4000')]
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
     * @var list<array{label: string, icon: string, prompt: string}>
     */
    public const array SUGGESTIONS = [
        ['label' => 'Painel', 'icon' => 'chart-bar', 'prompt' => 'Um painel de vendas por loja com metas do mês e evolução por semana.'],
        ['label' => 'Ferramenta interna', 'icon' => 'wrench-screwdriver', 'prompt' => 'Uma ferramenta interna para a equipe registrar e acompanhar pedidos de manutenção das lojas.'],
        ['label' => 'Formulário', 'icon' => 'clipboard-document-list', 'prompt' => 'Um formulário de checklist de abertura de loja, com fotos e assinatura do gerente.'],
        ['label' => 'Relatório', 'icon' => 'document-chart-bar', 'prompt' => 'Um relatório de rupturas de estoque por loja e por fornecedor, com exportação para Excel.'],
        ['label' => 'Cadastro', 'icon' => 'rectangle-stack', 'prompt' => 'Um cadastro de fornecedores com contatos, prazos de entrega e busca.'],
    ];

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

    /**
     * Takes a file off the first request.
     */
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
            $started = app(StartProjectFromPrompt::class)->handle(Auth::user(), $this->prompt, $this->planMode, $this->attachments, $this->skillIds);
        } catch (DailyQuotaExceeded $exception) {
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
     * @return array{catalog: list<array{id: int, title: string, description: string, author: ?string, active: bool}>, platform: list<array{name: string, description: string}>}
     */
    #[Computed]
    public function skillPicker(): array
    {
        return app(SkillPickerQuery::class)->handle(Auth::user(), null);
    }

    public function render(): View
    {
        return view('livewire.projects.create', ['suggestions' => self::SUGGESTIONS]);
    }
}
