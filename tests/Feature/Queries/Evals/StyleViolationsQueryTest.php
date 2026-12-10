<?php

declare(strict_types=1);

use App\Models\Project;
use App\Queries\Evals\StyleViolationsQuery;
use App\Services\Workspace\ProjectWorkspace;

usesTemporaryWorkspaces();

beforeEach(function (): void {
    $this->project = Project::factory()->create();
    app(ProjectWorkspace::class)->initialize($this->project);
});

it('finds colors written outside the design tokens in the app code', function (): void {
    $workspace = app(ProjectWorkspace::class);
    $workspace->writeFile($this->project, 'src/pages/Vendas.tsx', <<<'TSX'
        export default () => (
          <div className="bg-white text-gray-600 border-red-500/50 hover:bg-blue-50">
            <span style={{ color: "#E3001B" }} className="text-pf-brand bg-primary text-muted-foreground">x</span>
          </div>
        );
        TSX);
    $workspace->writeFile($this->project, 'src/lib/chart.ts', 'export const colors = ["#fff", "#123456"];');

    $violations = app(StyleViolationsQuery::class)->handle($this->project);

    expect($violations)->toBe([
        'src/lib/chart.ts: #fff',
        'src/lib/chart.ts: #123456',
        'src/pages/Vendas.tsx: bg-white',
        'src/pages/Vendas.tsx: text-gray-600',
        'src/pages/Vendas.tsx: border-red-500',
        'src/pages/Vendas.tsx: bg-blue-50',
        'src/pages/Vendas.tsx: #E3001B',
    ]);
});

it('leaves out the shadcn components and the generated design tokens of the template', function (): void {
    $workspace = app(ProjectWorkspace::class);
    $workspace->writeFile($this->project, 'src/components/ui/odd.tsx', 'export const a = "bg-white #fff";');
    // The template ships src/design-tokens.css, full of hex values.

    expect(app(StyleViolationsQuery::class)->handle($this->project))->toBe([]);
});

it('leaves out the platform code a presentation ships with', function (): void {
    $deck = Project::factory()->deck()->create();
    app(ProjectWorkspace::class)->initialize($deck);

    expect(app(StyleViolationsQuery::class)->handle($deck))->toBe([]);
});
