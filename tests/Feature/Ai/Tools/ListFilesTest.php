<?php

declare(strict_types=1);

use App\Ai\Tools\ListFiles;
use App\Models\Project;
use App\Services\Workspace\ProjectWorkspace;
use Laravel\Ai\Tools\Request;

usesTemporaryWorkspaces();

beforeEach(function (): void {
    $this->project = Project::factory()->create();
    $this->workspace = app(ProjectWorkspace::class);
    $this->workspace->initialize($this->project);
});

it('lists the project files', function (): void {
    $output = (string) (new ListFiles($this->project, $this->workspace))->handle(new Request([]));

    expect($output)->toContain('src/App.tsx')->toContain('package.json');
});
