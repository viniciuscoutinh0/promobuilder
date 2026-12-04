<?php

declare(strict_types=1);

use App\Ai\Tools\WriteFile;
use App\Models\Project;
use App\Services\Workspace\ProjectWorkspace;
use Laravel\Ai\Tools\Request;

usesTemporaryWorkspaces();

beforeEach(function (): void {
    $this->project = Project::factory()->create();
    $this->workspace = app(ProjectWorkspace::class);
    $this->workspace->initialize($this->project);
});

it('writes a file and reports it', function (): void {
    $output = (string) (new WriteFile($this->project, $this->workspace))
        ->handle(new Request(['path' => 'src/pages/About.tsx', 'content' => 'export default () => null;']));

    expect($output)->toContain('src/pages/About.tsx')
        ->and($this->workspace->readFile($this->project, 'src/pages/About.tsx'))->toBe('export default () => null;');
});

it('returns a path outside the project to the model as an error instead of throwing', function (): void {
    $write = (string) (new WriteFile($this->project, $this->workspace))
        ->handle(new Request(['path' => '../escape.txt', 'content' => 'x']));

    expect($write)->toStartWith('Error:');
});
