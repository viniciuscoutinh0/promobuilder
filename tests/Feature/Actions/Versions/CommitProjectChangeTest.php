<?php

declare(strict_types=1);

use App\Actions\Chat\CancelGeneration;
use App\Actions\Versions\CommitProjectChange;
use App\Actions\Versions\RecordVersion;
use App\Enums\MessageStatus;
use App\Enums\VersionSource;
use App\Exceptions\Chat\GenerationInProgress;
use App\Jobs\BuildVersionJob;
use App\Models\Message;
use App\Services\Chat\CancellationSignal;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\Queue;

usesTemporaryWorkspaces();

beforeEach(function (): void {
    Queue::fake([BuildVersionJob::class]);
    $this->project = projectFromTemplate();
    $this->workspace = app(ProjectWorkspace::class);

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

it('undoes the commit when recording its version fails', function (): void {
    $headBefore = $this->workspace->head($this->project);
    $this->mock(RecordVersion::class)->shouldReceive('handle')->andThrow(new RuntimeException('lock wait timeout'));

    expect(fn () => ($this->commitChange)(fn () => $this->workspace->writeFile($this->project, 'src/a.ts', 'x')))
        ->toThrow(RuntimeException::class, 'lock wait timeout');

    expect($this->workspace->head($this->project))->toBe($headBefore)
        ->and($this->workspace->listFiles($this->project))->not->toContain('src/a.ts');
});

it('refuses while the agent is working on the project', function (): void {
    Message::factory()->for($this->project)->pending()->create(['status' => MessageStatus::Running]);

    expect(fn () => ($this->commitChange)(fn () => $this->workspace->writeFile($this->project, 'src/a.ts', 'x')))
        ->toThrow(GenerationInProgress::class);

    expect($this->workspace->listFiles($this->project))->not->toContain('src/a.ts');
});

it('refuses after a stop until the stopped run has ended', function (): void {
    $answer = Message::factory()->for($this->project)->assistant()->create(['status' => MessageStatus::Running]);
    app(CancelGeneration::class)->handle($answer);

    // The run still writes until its next stream event; a restore now would commit its half edits.
    expect(fn () => ($this->commitChange)(fn () => null, recordUnchanged: true))
        ->toThrow(GenerationInProgress::class);

    app(CancellationSignal::class)->clear($answer);

    expect(($this->commitChange)(fn () => null, recordUnchanged: true))->not->toBeNull();
});

it('never commits what was left uncommitted in the workspace before the change', function (): void {
    $headBefore = $this->workspace->head($this->project);
    $this->workspace->writeFile($this->project, 'src/stray.ts', 'half written by a stopped run');

    $version = ($this->commitChange)(fn () => $this->workspace->writeFile($this->project, 'src/a.ts', 'x'));

    expect($this->workspace->changedFiles($this->project, $headBefore, $version->commit_sha))->toBe(['src/a.ts']);
});
