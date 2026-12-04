<?php

declare(strict_types=1);

use App\Ai\Tools\ReadFile;
use App\Models\Project;
use App\Services\Workspace\ProjectWorkspace;
use Laravel\Ai\Tools\Request;

usesTemporaryWorkspaces();

beforeEach(function (): void {
    $this->project = Project::factory()->create();
    $this->workspace = app(ProjectWorkspace::class);
    $this->workspace->initialize($this->project);
});

it('reads a file', function (): void {
    $output = (string) (new ReadFile($this->project, $this->workspace))->handle(new Request(['path' => 'src/pages/Index.tsx']));

    expect($output)->toContain('const Index');
});

it('tells the agent a binary file cannot be read as text', function (): void {
    $read = (string) (new ReadFile($this->project, $this->workspace))->handle(new Request(['path' => 'public/brand/icone.png']));

    expect($read)->toStartWith('Error:')->toContain('binary')
        ->and(json_encode($read))->not->toBeFalse();
});

it('returns a missing file to the model as an error instead of throwing', function (): void {
    $read = (string) (new ReadFile($this->project, $this->workspace))->handle(new Request(['path' => 'src/missing.tsx']));

    expect($read)->toStartWith('Error:');
});
