<?php

declare(strict_types=1);

namespace App\Enums;

use App\Services\Workspace\ProjectSpec;

/**
 * What a project is: an app or a presentation, chosen when the project is created (ADR 0014).
 * Everything that differs between the kinds is decided here.
 */
enum ProjectKind: string
{
    case App = 'app';
    case Deck = 'deck';

    public function label(): string
    {
        return match ($this) {
            self::App => 'App',
            self::Deck => 'Apresentação',
        };
    }

    /**
     * Flux icon of the kind, shown on the project cards and on the new project screen.
     */
    public function icon(): string
    {
        return match ($this) {
            self::App => 'window',
            self::Deck => 'presentation-chart-bar',
        };
    }

    /**
     * Whether the Mais panel has the section, and the feature behind it exists: a presentation sends
     * no emails and has no app roles, only a presentation is delivered on a schedule.
     */
    public function serves(ProjectSection $section): bool
    {
        return match ($section) {
            ProjectSection::Emails, ProjectSection::Roles, ProjectSection::Routines => $this === self::App,
            ProjectSection::Schedules => $this === self::Deck,
            default => true,
        };
    }

    /**
     * Whether the published project offers its .pptx and PDF downloads (ADR 0016).
     */
    public function exports(): bool
    {
        return $this === self::Deck;
    }

    /**
     * Whether a build fails when the code names company data not approved for the project: a
     * presentation is shown to an audience, so it must never open with slides the gateway refuses.
     */
    public function checksDataSourcesOnBuild(): bool
    {
        return $this === self::Deck;
    }

    /**
     * Whether app.config.json may declare a table with this access. A presentation only reads, and a
     * scheduled delivery mails everyone the data as its owner sees it, so it has no per-user rows (ADR 0017).
     */
    public function allowsTableAccess(TableAccess $access): bool
    {
        return $this === self::App || $access === TableAccess::ReadOnly;
    }

    /**
     * Whether the preview marks texts with their field in the deck's source, for Visual Edits (ADR 0015).
     */
    public function hasDeckFields(): bool
    {
        return $this === self::Deck;
    }

    /**
     * The request that builds the project from its approved SPEC.md.
     */
    public function buildRequest(): string
    {
        return match ($this) {
            self::App => 'Construa o app seguindo o SPEC.md.',
            self::Deck => 'Monte a apresentação seguindo o roteiro do SPEC.md.',
        };
    }

    /**
     * The level-2 sections of SPEC.md, in order, as the planning skill asks for them
     * (resources/agent-skills/planning/SKILL.md). A presentation's SPEC.md is its outline (ADR 0015).
     *
     * @return list<string>
     */
    public function specSections(): array
    {
        return match ($this) {
            self::App => ['Objetivo', 'Quem usa e acesso', 'Telas e fluxos', 'Dados', 'Regras de negócio', 'Fora do escopo', ProjectSpec::ASSUMED_DECISIONS],
            self::Deck => ['Objetivo', 'Público e reunião', 'Roteiro', 'Dados', 'Fora do escopo', ProjectSpec::ASSUMED_DECISIONS],
        };
    }

    /**
     * Title of the spec card in the chat.
     */
    public function specTitle(): string
    {
        return match ($this) {
            self::App => 'Spec do app',
            self::Deck => 'Roteiro da apresentação',
        };
    }

    /**
     * The spec card's button that approves the draft and builds.
     */
    public function approveSpecLabel(): string
    {
        return match ($this) {
            self::App => 'Aprovar e gerar app',
            self::Deck => 'Aprovar e gerar apresentação',
        };
    }

    /**
     * Placeholder of the new project screen's prompt.
     */
    public function promptPlaceholder(): string
    {
        return match ($this) {
            self::App => 'Descreva o app que você quer construir…',
            self::Deck => 'Descreva a apresentação que você quer montar…',
        };
    }

    /**
     * Starting prompts offered on the new project screen.
     *
     * @return list<array{label: string, icon: string, prompt: string}>
     */
    public function suggestions(): array
    {
        return match ($this) {
            self::App => [
                ['label' => 'Painel', 'icon' => 'chart-bar', 'prompt' => 'Um painel de vendas por loja com metas do mês e evolução por semana.'],
                ['label' => 'Ferramenta interna', 'icon' => 'wrench-screwdriver', 'prompt' => 'Uma ferramenta interna para a equipe registrar e acompanhar pedidos de manutenção das lojas.'],
                ['label' => 'Formulário', 'icon' => 'clipboard-document-list', 'prompt' => 'Um formulário de checklist de abertura de loja, com fotos e assinatura do gerente.'],
                ['label' => 'Relatório', 'icon' => 'document-chart-bar', 'prompt' => 'Um relatório de rupturas de estoque por loja e por fornecedor, com exportação para Excel.'],
                ['label' => 'Cadastro', 'icon' => 'rectangle-stack', 'prompt' => 'Um cadastro de fornecedores com contatos, prazos de entrega e busca.'],
            ],
            self::Deck => [
                ['label' => 'Resultado do mês', 'icon' => 'chart-bar', 'prompt' => 'Uma apresentação do resultado do mês: vendas por loja contra a meta, os destaques e os pontos de atenção.'],
                ['label' => 'Reunião semanal', 'icon' => 'calendar-days', 'prompt' => 'Uma apresentação para a reunião semanal de vendas, com os números da semana e a comparação com a semana anterior.'],
                ['label' => 'Projeto', 'icon' => 'flag', 'prompt' => 'Uma apresentação de status de projeto: objetivo, cronograma, o que foi entregue, riscos e próximos passos.'],
                ['label' => 'Treinamento', 'icon' => 'academic-cap', 'prompt' => 'Uma apresentação de treinamento para as lojas sobre o novo processo de trocas, passo a passo.'],
            ],
        };
    }

    /**
     * Folder copied into every new project of this kind, after its shared files.
     */
    public function templatePath(): string
    {
        return (string) config("promobuilder.templates.{$this->value}");
    }

    /**
     * Folder of the files every kind may share: the app template (ADR 0014).
     */
    public static function sharedTemplatePath(): string
    {
        return self::App->templatePath();
    }

    /**
     * Files of the shared template a new project of this kind starts with, under the same path.
     *
     * @return list<string>
     */
    public function sharedTemplateFiles(): array
    {
        return config("promobuilder.shared_template_files.{$this->value}", []);
    }
}
