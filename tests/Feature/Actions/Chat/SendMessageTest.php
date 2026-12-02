<?php

declare(strict_types=1);

use App\Actions\Chat\SendMessage;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Exceptions\Chat\DailyQuotaExceeded;
use App\Exceptions\Chat\GenerationInProgress;
use App\Jobs\GenerateChangeJob;
use App\Models\Message;
use App\Models\Project;
use App\Models\TokenUsage;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

it('stores the prompt, a pending answer and queues the generation', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();

    $answer = app(SendMessage::class)->handle($project, $project->owner, 'Crie uma tela de login');

    $prompt = $project->messages()->where('role', MessageRole::User->value)->sole();
    expect($prompt->content)->toBe('Crie uma tela de login')
        ->and($prompt->user_id)->toBe($project->owner_id)
        ->and($answer->role)->toBe(MessageRole::Assistant)
        ->and($answer->status)->toBe(MessageStatus::Pending);
    Queue::assertPushed(GenerateChangeJob::class, fn (GenerateChangeJob $job): bool => $job->promptId === $prompt->id && $job->answerId === $answer->id);
});

it('refuses a new prompt while a generation is pending or running', function (MessageStatus $status): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    Message::factory()->for($project)->assistant()->create(['status' => $status]);

    expect(fn () => app(SendMessage::class)->handle($project, $project->owner, 'Outra mudança'))
        ->toThrow(GenerationInProgress::class);
    Queue::assertNothingPushed();
})->with([MessageStatus::Pending, MessageStatus::Running]);

it('refuses a prompt when the user spent the daily quota', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $user = User::factory()->create(['daily_token_limit' => 1000]);
    $project = Project::factory()->for($user, 'owner')->create();
    TokenUsage::factory()->for($user)->create(['input_tokens' => 800, 'output_tokens' => 200]);

    expect(fn () => app(SendMessage::class)->handle($project, $user, 'Mais uma'))
        ->toThrow(DailyQuotaExceeded::class);
});

it('ignores token usage from previous days', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $user = User::factory()->create(['daily_token_limit' => 1000]);
    $project = Project::factory()->for($user, 'owner')->create();
    TokenUsage::factory()->for($user)->create(['date' => now()->subDay()->toDateString(), 'input_tokens' => 5000]);

    app(SendMessage::class)->handle($project, $user, 'Mais uma');

    Queue::assertPushed(GenerateChangeJob::class);
});

it('keeps the files attached to the request', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();

    app(SendMessage::class)->handle($project, $project->owner, 'Use a planilha', attachments: [3, 7]);

    expect($project->messages()->where('role', MessageRole::User->value)->sole()->attachments)->toBe([3, 7]);
});
