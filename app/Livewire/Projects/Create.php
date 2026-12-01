<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Chat\EnsureDailyQuota;
use App\Actions\Chat\SendMessage;
use App\Actions\Projects\CreateProject;
use App\Exceptions\Chat\DailyQuotaExceeded;
use App\Models\Project;
use App\Support\ProjectName;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * The start screen: one request creates the project, names it and sends the request to the agent
 * (docs/design.md, "Layout inspirado no Lovable").
 */
#[Title('Novo projeto')]
final class Create extends Component
{
    #[Validate('required|string|max:4000')]
    public string $prompt = '';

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

        // Checked before creating: a spent quota would leave an empty project behind.
        try {
            app(EnsureDailyQuota::class)->handle(Auth::user());
        } catch (DailyQuotaExceeded) {
            $this->addError('prompt', 'Você atingiu o limite diário de uso da IA. Tente amanhã ou peça ao administrador para aumentar o seu limite.');

            return;
        }

        $project = app(CreateProject::class)->handle(Auth::user(), ProjectName::fromPrompt($this->prompt));

        try {
            app(SendMessage::class)->handle($project, Auth::user(), $this->prompt, planMode: $this->planMode);
        } catch (DailyQuotaExceeded) {
            // Spent by another tab in the meantime: the project exists, open it and explain.
            Flux::toast('Projeto criado, mas você atingiu o limite diário de uso da IA. Envie o pedido amanhã.', variant: 'warning');
        }

        $this->redirectRoute('projects.show', $project, navigate: true);
    }

    public function render(): View
    {
        return view('livewire.projects.create', ['suggestions' => self::SUGGESTIONS]);
    }
}
