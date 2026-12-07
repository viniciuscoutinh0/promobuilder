<?php

declare(strict_types=1);

use App\Actions\Chat\GenerateChange;
use App\Ai\Agents\CodeAgent;
use App\Enums\MessageStatus;
use App\Jobs\GenerateChangeJob;
use App\Models\Message;
use App\Services\Workspace\ProjectWorkspace;

usesTemporaryWorkspaces();
usesConfiguredAi();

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

it('is never handed out again while it runs, and the worker lets it reach its own timeout', function (string $composeFile): void {
    preg_match('/queue:(?:work|listen) redis .*--timeout=(\d+)/', (string) file_get_contents(base_path($composeFile)), $worker);

    expect($worker)->not->toBeEmpty()
        ->and((int) $worker[1])->toBeGreaterThan(GenerateChangeJob::TIMEOUT_SECONDS)
        ->and(config('queue.connections.redis.retry_after'))->toBeGreaterThan((int) $worker[1]);
})->with(['compose.yaml', 'compose.override.yaml']); // compose.prod.yaml keeps compose.yaml's command.
