<?php

declare(strict_types=1);

use App\Ai\Tools\DeleteFile;
use App\Ai\Tools\ListFiles;
use App\Ai\Tools\ReadFile;
use App\Ai\Tools\WriteFile;
use App\Models\Project;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\File;
use Laravel\Ai\Tools\Request;

beforeEach(function (): void {
    $this->workspacesPath = sys_get_temp_dir().'/promobuilder-tests-'.uniqid();
    config()->set('promobuilder.workspaces_path', $this->workspacesPath);
    $this->project = Project::factory()->create();
    $this->workspace = app(ProjectWorkspace::class);
    $this->workspace->initialize($this->project);
});

afterEach(function (): void {
    File::deleteDirectory($this->workspacesPath);
});

it('tells the agent a binary file cannot be read as text', function (): void {
    $read = (string) (new ReadFile($this->project, $this->workspace))->handle(new Request(['path' => 'public/brand/icone.png']));

    expect($read)->toStartWith('Error:')->toContain('binary')
        ->and(json_encode($read))->not->toBeFalse();
});

it('lists the project files', function (): void {
    $output = (string) (new ListFiles($this->project, $this->workspace))->handle(new Request([]));

    expect($output)->toContain('src/App.tsx')->toContain('package.json');
});

it('reads a file', function (): void {
    $output = (string) (new ReadFile($this->project, $this->workspace))->handle(new Request(['path' => 'src/pages/Index.tsx']));

    expect($output)->toContain('const Index');
});

it('writes a file and reports it', function (): void {
    $output = (string) (new WriteFile($this->project, $this->workspace))
        ->handle(new Request(['path' => 'src/pages/About.tsx', 'content' => 'export default () => null;']));

    expect($output)->toContain('src/pages/About.tsx')
        ->and($this->workspace->readFile($this->project, 'src/pages/About.tsx'))->toBe('export default () => null;');
});

it('deletes a file', function (): void {
    (new DeleteFile($this->project, $this->workspace))->handle(new Request(['path' => 'src/pages/NotFound.tsx']));

    expect($this->workspace->listFiles($this->project))->not->toContain('src/pages/NotFound.tsx');
});

it('returns workspace errors to the model instead of throwing', function (): void {
    $write = (string) (new WriteFile($this->project, $this->workspace))
        ->handle(new Request(['path' => '../escape.txt', 'content' => 'x']));
    $read = (string) (new ReadFile($this->project, $this->workspace))
        ->handle(new Request(['path' => 'src/missing.tsx']));

    expect($write)->toStartWith('Error:')->and($read)->toStartWith('Error:');
});
