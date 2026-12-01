<?php

declare(strict_types=1);

use App\Actions\Chat\GenerateChange;
use App\Ai\Agents\CodeAgent;
use App\Enums\MessageStatus;
use App\Events\GenerationUpdated;
use App\Jobs\GenerateChangeJob;
use App\Models\Message;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;

it('ignores messages that no longer exist', function (): void {
    CodeAgent::fake()->preventStrayPrompts();

    (new GenerateChangeJob(998, 999))->handle(app(GenerateChange::class));

    CodeAgent::assertNeverPrompted();
});

it('marks an unfinished answer as failed, cleans its edits and notifies watchers', function (): void {
    config()->set('promobuilder.workspaces_path', $path = sys_get_temp_dir().'/promobuilder-tests-'.uniqid());
    Event::fake([GenerationUpdated::class]);
    $answer = Message::factory()->pending()->create();
    $workspace = app(ProjectWorkspace::class);
    $workspace->initialize($answer->project);
    $workspace->writeFile($answer->project, 'src/half.tsx', 'broken');

    (new GenerateChangeJob(1, $answer->id))->failed(new RuntimeException('timeout'));

    expect($answer->refresh()->status)->toBe(MessageStatus::Failed)
        ->and($workspace->listFiles($answer->project))->not->toContain('src/half.tsx');
    Event::assertDispatched(GenerationUpdated::class);
    File::deleteDirectory($path);
});

it('leaves a finished answer untouched', function (): void {
    $answer = Message::factory()->assistant()->create();

    (new GenerateChangeJob(1, $answer->id))->failed(new RuntimeException('timeout'));

    expect($answer->refresh()->status)->toBe(MessageStatus::Completed);
});
