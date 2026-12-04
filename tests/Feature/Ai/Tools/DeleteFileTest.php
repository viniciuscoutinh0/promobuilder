<?php

declare(strict_types=1);

use App\Ai\Tools\DeleteFile;
use App\Models\Project;
use App\Services\Workspace\ProjectWorkspace;
use Laravel\Ai\Tools\Request;

usesTemporaryWorkspaces();

beforeEach(function (): void {
    $this->project = Project::factory()->create();
    $this->workspace = app(ProjectWorkspace::class);
    $this->workspace->initialize($this->project);
});

it('deletes a file', function (): void {
    $this->workspace->writeFile($this->project, 'src/pages/Old.tsx', 'export default () => null;');

    $output = (string) (new DeleteFile($this->project, $this->workspace))->handle(new Request(['path' => 'src/pages/Old.tsx']));

    expect($output)->not->toStartWith('Error:')
        ->and($this->workspace->listFiles($this->project))->not->toContain('src/pages/Old.tsx');
});
