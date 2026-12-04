<?php

declare(strict_types=1);

use App\Actions\Versions\CommitProjectChange;
use App\Actions\Versions\RecordVersion;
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
    app(RecordVersion::class)->handle($this->project, $this->workspace->initialize($this->project), VersionSource::Template);

    $this->commitChange = fn (Closure $change, bool $recordUnchanged = false) => app(CommitProjectChange::class)->handle(
        $this->project,
        $this->project->owner,
        VersionSource::Manual,
        'Manual edit',
        'Editou',
        $change,
        $recordUnchanged,
    );
});

afterEach(function (): void {
    File::deleteDirectory($this->workspacesPath);
});

it('commits the change as the new current version and queues its build', function (): void {
    $version = ($this->commitChange)(fn () => $this->workspace->writeFile($this->project, 'src/a.ts', 'x'));

    expect($version->number)->toBe(2)
        ->and($version->source)->toBe(VersionSource::Manual)
        ->and($version->summary)->toBe('Editou')
        ->and($this->project->refresh()->current_version_id)->toBe($version->id);
    Queue::assertPushed(BuildVersionJob::class, 2);
});

it('records nothing when no file changed', function (): void {
    expect(($this->commitChange)(fn () => null))->toBeNull()
        ->and($this->project->versions()->count())->toBe(1);
});

it('records a version on the current commit when asked to even without changes', function (): void {
    $version = ($this->commitChange)(fn () => null, recordUnchanged: true);

    expect($version->commit_sha)->toBe($this->workspace->head($this->project));
});

it('discards what the change wrote when it fails', function (): void {
    expect(fn () => ($this->commitChange)(function (): void {
        $this->workspace->writeFile($this->project, 'src/a.ts', 'x');

        throw new RuntimeException('half way');
    }))->toThrow(RuntimeException::class);

    expect($this->workspace->listFiles($this->project))->not->toContain('src/a.ts')
        ->and($this->project->versions()->count())->toBe(1);
});

it('refuses while the agent is working on the project', function (): void {
    Message::factory()->for($this->project)->pending()->create(['status' => MessageStatus::Running]);

    expect(fn () => ($this->commitChange)(fn () => $this->workspace->writeFile($this->project, 'src/a.ts', 'x')))
        ->toThrow(GenerationInProgress::class);

    expect($this->workspace->listFiles($this->project))->not->toContain('src/a.ts');
});
