<?php

declare(strict_types=1);

use App\Actions\Chat\GenerateChange;
use App\Ai\Agents\CodeAgent;
use App\Enums\MessageStatus;
use App\Jobs\GenerateChangeJob;
use App\Models\Message;
use App\Services\Workspace\ProjectWorkspace;

usesTemporaryWorkspaces();

it('ignores messages that no longer exist', function (): void {
    CodeAgent::fake()->preventStrayPrompts();

    (new GenerateChangeJob(998, 999))->handle(app(GenerateChange::class));

    CodeAgent::assertNeverPrompted();
});

it('marks an unfinished answer as failed after the last attempt', function (): void {
    $answer = Message::factory()->pending()->create();
    app(ProjectWorkspace::class)->initialize($answer->project);

    (new GenerateChangeJob(1, $answer->id))->failed(new RuntimeException('timeout'));

    expect($answer->refresh()->status)->toBe(MessageStatus::Failed);
});

it('leaves a finished answer untouched', function (): void {
    $answer = Message::factory()->assistant()->create();

    (new GenerateChangeJob(1, $answer->id))->failed(new RuntimeException('timeout'));

    expect($answer->refresh()->status)->toBe(MessageStatus::Completed);
});
