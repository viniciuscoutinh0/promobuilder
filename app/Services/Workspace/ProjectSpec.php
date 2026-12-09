<?php

declare(strict_types=1);

namespace App\Services\Workspace;

use App\Enums\ProjectKind;
use App\Models\Project;

/**
 * The project's functional spec, SPEC.md (ADR 0006): what the planning mode writes as a draft, what an
 * approval commits, and what every run reads. Its sections are set by the planning skill.
 */
final readonly class ProjectSpec
{
    public const string PATH = 'SPEC.md';

    /**
     * The section where the agent records what it decided without an answer.
     */
    public const string ASSUMED_DECISIONS = 'Decisões assumidas';

    /**
     * The sections the planning skill asks for (resources/agent-skills/planning/SKILL.md), in order.
     */
    public const array SECTIONS = ['Objetivo', 'Quem usa e acesso', 'Telas e fluxos', 'Dados', 'Regras de negócio', 'Fora do escopo', self::ASSUMED_DECISIONS];

    /**
     * The sections of a presentation's SPEC.md, its outline (roteiro) of slides (ADR 0015).
     */
    public const array DECK_SECTIONS = ['Objetivo', 'Público e reunião', 'Roteiro', 'Dados', 'Fora do escopo', self::ASSUMED_DECISIONS];

    public function __construct(private ProjectWorkspace $workspace) {}

    public function read(Project $project): ?string
    {
        return $this->workspace->readIfExists($project, self::PATH);
    }

    /**
     * Whether the spec has every section of its kind of project as a level-2 heading.
     */
    public function hasEverySection(string $spec, ProjectKind $kind = ProjectKind::App): bool
    {
        foreach ($kind === ProjectKind::Deck ? self::DECK_SECTIONS : self::SECTIONS as $section) {
            if (preg_match('/^## '.preg_quote($section, '/').'\s*$/mu', $spec) !== 1) {
                return false;
            }
        }

        return true;
    }

    public function write(Project $project, string $spec): void
    {
        $this->workspace->writeFile($project, self::PATH, $spec);
    }

    /**
     * Writes the pending draft, if any, into the workspace, uncommitted, so a planning run reads and
     * revises it. Returns the SPEC.md the run starts from.
     */
    public function openDraft(Project $project, ?string $draft): ?string
    {
        if ($draft !== null) {
            $this->write($project, $draft);

            return $draft;
        }

        return $this->read($project);
    }

    /**
     * Ends a planning run: the project never changes, what it wrote to SPEC.md becomes the new draft.
     *
     * @return string|null The new draft, or null when the run left SPEC.md as it found it.
     */
    public function takeDraft(Project $project, ?string $before): ?string
    {
        $spec = $this->read($project);
        $this->workspace->discardChanges($project);

        return $spec !== null && $spec !== $before ? $spec : null;
    }
}
