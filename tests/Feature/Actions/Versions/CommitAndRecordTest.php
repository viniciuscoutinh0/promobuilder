<?php

declare(strict_types=1);

use App\Actions\Versions\CommitAndRecord;
use App\Jobs\BuildVersionJob;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

usesTemporaryWorkspaces();

beforeEach(function (): void {
    Queue::fake([BuildVersionJob::class]);
    $this->project = projectFromTemplate();
    $this->workspace = app(ProjectWorkspace::class);
    $this->workspace->writeFile($this->project, 'src/a.ts', 'x');
});

it('undoes the commit when recording its version fails', function (): void {
    $headBefore = $this->workspace->head($this->project);
    $committed = null;

    expect(function () use (&$committed): void {
        app(CommitAndRecord::class)->handle($this->project, 'Edit', function (?string $sha) use (&$committed): never {
            $committed = $sha;

            throw new RuntimeException('lock wait timeout');
        });
    })->toThrow(RuntimeException::class, 'lock wait timeout');

    expect($committed)->not->toBeNull()
        ->and($this->workspace->head($this->project))->toBe($headBefore);
});

it('keeps the commit once its version is saved, even if work queued after the save fails', function (): void {
    $committed = null;

    expect(function () use (&$committed): void {
        app(CommitAndRecord::class)->handle($this->project, 'Edit', function (?string $sha) use (&$committed): void {
            $committed = $sha;
            DB::afterCommit(fn () => throw new RuntimeException('redis unavailable'));
        });
    })->toThrow(RuntimeException::class, 'redis unavailable');

    expect($committed)->not->toBeNull()
        ->and($this->workspace->head($this->project))->toBe($committed);
});
