<?php

declare(strict_types=1);

use App\Actions\Chat\FailGeneration;
use App\Enums\MessageStatus;
use App\Events\GenerationUpdated;
use App\Models\Message;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\Event;

usesTemporaryWorkspaces();

it('fails a running answer, cleans its edits and notifies watchers', function (): void {
    Event::fake([GenerationUpdated::class]);
    $answer = Message::factory()->pending()->create(['status' => MessageStatus::Running]);
    $workspace = app(ProjectWorkspace::class);
    $workspace->initialize($answer->project);
    $workspace->writeFile($answer->project, 'src/half.tsx', 'broken');

    $failed = app(FailGeneration::class)->handle($answer, 'boom');

    expect($failed)->toBeTrue()
        ->and($answer->refresh()->status)->toBe(MessageStatus::Failed)
        ->and($answer->error)->toBe('boom')
        ->and($workspace->listFiles($answer->project))->not->toContain('src/half.tsx');
    Event::assertDispatched(GenerationUpdated::class);
});

it('keeps an answer cancelled after it was read, and leaves the workspace alone', function (): void {
    Event::fake([GenerationUpdated::class]);
    $answer = Message::factory()->pending()->create(['status' => MessageStatus::Running]);
    $workspace = app(ProjectWorkspace::class);
    $workspace->initialize($answer->project);
    $workspace->writeFile($answer->project, 'src/next-run.tsx', 'in progress');
    Message::query()->whereKey($answer->id)->update(['status' => MessageStatus::Cancelled->value]);

    $failed = app(FailGeneration::class)->handle($answer, 'boom');

    expect($failed)->toBeFalse()
        ->and($answer->refresh()->status)->toBe(MessageStatus::Cancelled)
        ->and($workspace->listFiles($answer->project))->toContain('src/next-run.tsx');
    Event::assertNotDispatched(GenerationUpdated::class);
});
