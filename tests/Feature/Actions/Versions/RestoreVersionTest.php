<?php

declare(strict_types=1);

use App\Actions\Versions\RecordVersion;
use App\Actions\Versions\RestoreVersion;
use App\Enums\MessageStatus;
use App\Enums\VersionSource;
use App\Exceptions\Chat\GenerationInProgress;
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
    $this->first = app(RecordVersion::class)->handle($this->project, $this->workspace->initialize($this->project), VersionSource::Template);
    $this->workspace->writeFile($this->project, 'src/pages/About.tsx', 'about');
    app(RecordVersion::class)->handle($this->project, $this->workspace->commit($this->project, 'About'), VersionSource::Chat);
});

afterEach(function (): void {
    File::deleteDirectory($this->workspacesPath);
});

it('restores an earlier version as a new current version', function (): void {
    $restored = app(RestoreVersion::class)->handle($this->first, $this->project->owner);

    expect($restored->number)->toBe(3)
        ->and($restored->source)->toBe(VersionSource::Restore)
        ->and($restored->summary)->toBe('Restaurou a versão 1')
        ->and($this->project->refresh()->current_version_id)->toBe($restored->id)
        ->and($this->workspace->listFiles($this->project))->not->toContain('src/pages/About.tsx');
});

it('refuses to restore while a generation is running', function (): void {
    Message::factory()->for($this->project)->pending()->create(['status' => MessageStatus::Running]);

    expect(fn () => app(RestoreVersion::class)->handle($this->first, $this->project->owner))
        ->toThrow(GenerationInProgress::class);
});
