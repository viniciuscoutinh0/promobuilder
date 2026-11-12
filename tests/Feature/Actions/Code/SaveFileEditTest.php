<?php

declare(strict_types=1);

use App\Actions\Code\SaveFileEdit;
use App\Actions\Versions\RecordVersion;
use App\Enums\MessageStatus;
use App\Enums\VersionSource;
use App\Exceptions\Chat\GenerationInProgress;
use App\Exceptions\Workspace\InvalidWorkspacePath;
use App\Exceptions\Workspace\WorkspaceCommandFailed;
use App\Jobs\BuildVersionJob;
use App\Models\Message;
use App\Models\Project;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->workspacesPath = sys_get_temp_dir().'/promobuilder-tests-'.uniqid();
    config()->set('promobuilder.workspaces_path', $this->workspacesPath);
    Queue::fake([BuildVersionJob::class]);
    $this->project = Project::factory()->create();
    $this->workspace = app(ProjectWorkspace::class);
    app(RecordVersion::class)->handle($this->project, $this->workspace->initialize($this->project), VersionSource::Template);
});

afterEach(function (): void {
    File::deleteDirectory($this->workspacesPath);
});

it('commits a manual edit as a new version', function (): void {
    $version = app(SaveFileEdit::class)->handle($this->project, $this->project->owner, 'src/pages/Index.tsx', 'export default () => null;');

    expect($version->source)->toBe(VersionSource::Manual)
        ->and($version->number)->toBe(2)
        ->and($version->summary)->toBe('Editou src/pages/Index.tsx')
        ->and($this->workspace->readFile($this->project, 'src/pages/Index.tsx'))->toBe('export default () => null;');
});

it('returns null when the content did not change', function (): void {
    $current = $this->workspace->readFile($this->project, 'src/pages/Index.tsx');

    expect(app(SaveFileEdit::class)->handle($this->project, $this->project->owner, 'src/pages/Index.tsx', $current))->toBeNull()
        ->and($this->project->versions()->count())->toBe(1);
});

it('refuses edits while the agent is working', function (): void {
    Message::factory()->for($this->project)->pending()->create(['status' => MessageStatus::Running]);

    expect(fn () => app(SaveFileEdit::class)->handle($this->project, $this->project->owner, 'src/pages/Index.tsx', 'x'))
        ->toThrow(GenerationInProgress::class);
});

it('refuses protected files', function (): void {
    expect(fn () => app(SaveFileEdit::class)->handle($this->project, $this->project->owner, 'package.json', '{}'))
        ->toThrow(InvalidWorkspacePath::class);
});

it('discards the written file when the commit fails', function (): void {
    $workspace = Mockery::mock(ProjectWorkspace::class)->makePartial();
    $workspace->shouldReceive('commit')->andThrow(WorkspaceCommandFailed::for(['commit'], 'disk full'));
    $workspace->shouldReceive('discardChanges')->once()->passthru();
    app()->instance(ProjectWorkspace::class, $workspace);

    expect(fn () => app(SaveFileEdit::class)->handle($this->project, $this->project->owner, 'src/pages/New.tsx', 'x'))
        ->toThrow(WorkspaceCommandFailed::class);

    expect($this->workspace->listFiles($this->project))->not->toContain('src/pages/New.tsx');
});
