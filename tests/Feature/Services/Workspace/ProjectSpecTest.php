<?php

declare(strict_types=1);

use App\Enums\ProjectKind;
use App\Models\Project;
use App\Services\Workspace\ProjectSpec;
use App\Services\Workspace\ProjectWorkspace;

usesTemporaryWorkspaces();

it('checks exactly the sections the planning skill asks for, in its order', function (ProjectKind $kind, int $block): void {
    $skill = (string) file_get_contents(resource_path('agent-skills/planning/SKILL.md'));
    preg_match_all('/```markdown\n(.*?)```/s', $skill, $templates);
    preg_match_all('/^## (.+)$/m', $templates[1][$block] ?? '', $headings);

    expect($headings[1])->toBe($kind->specSections());
})->with([
    'app' => [ProjectKind::App, 0],
    'presentation' => [ProjectKind::Deck, 1],
]);

it('accepts a spec only when it has every section as a heading', function (): void {
    $spec = app(ProjectSpec::class);
    $complete = "# App\n\n".collect(ProjectKind::App->specSections())->map(fn (string $section): string => "## {$section}\nTexto.")->implode("\n\n");

    expect($spec->hasEverySection($complete, ProjectKind::App))->toBeTrue()
        ->and($spec->hasEverySection(str_replace('## '.ProjectSpec::ASSUMED_DECISIONS, ProjectSpec::ASSUMED_DECISIONS, $complete), ProjectKind::App))->toBeFalse();
});

it('opens the pending draft for a planning run and takes back what the run wrote, leaving the project as it was', function (): void {
    $project = Project::factory()->create();
    $workspace = app(ProjectWorkspace::class);
    $workspace->initialize($project);
    $spec = app(ProjectSpec::class);

    $before = $spec->openDraft($project, '# Rascunho');
    $unchanged = $spec->takeDraft($project, $before);
    $spec->openDraft($project, '# Rascunho');
    $spec->write($project, '# Rascunho revisado');
    $revised = $spec->takeDraft($project, $before);

    expect($before)->toBe('# Rascunho')
        ->and($unchanged)->toBeNull()
        ->and($revised)->toBe('# Rascunho revisado')
        ->and($spec->read($project))->toBeNull();
});

it('checks the sections of the outline of a presentation', function (): void {
    $spec = app(ProjectSpec::class);
    $outline = "# Resultado\n\n".collect(ProjectKind::Deck->specSections())->map(fn (string $section): string => "## {$section}\nTexto.")->implode("\n\n");

    expect($spec->hasEverySection($outline, ProjectKind::Deck))->toBeTrue()
        ->and($spec->hasEverySection($outline, ProjectKind::App))->toBeFalse();
});
