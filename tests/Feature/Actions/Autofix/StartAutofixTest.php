<?php

declare(strict_types=1);

use App\Actions\Autofix\StartAutofix;
use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Jobs\GenerateChangeJob;
use App\Models\Message;
use App\Models\TokenUsage;
use App\Models\User;
use App\Models\Version;
use Illuminate\Support\Facades\Queue;

it('asks the agent to fix a failed build with the build log', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $version = Version::factory()->failedBuild()->create(['number' => 3, 'build_log' => 'src/App.tsx: Unexpected token']);
    $version->update(['created_by' => $version->project->owner_id]);

    $answer = app(StartAutofix::class)->handle($version->refresh());

    $prompt = Message::query()->where('role', MessageRole::User->value)->sole();
    expect($answer)->not->toBeNull()
        ->and($prompt->kind)->toBe(MessageKind::Autofix)
        ->and($prompt->autofix_attempt)->toBe(1)
        ->and($prompt->user_id)->toBe($version->project->owner_id)
        ->and($prompt->content)->toContain('Unexpected token');
    Queue::assertPushed(GenerateChangeJob::class);
});

it('counts attempts from the failed autofix version', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $version = Version::factory()->failedBuild()->create(['autofix_attempt' => 1]);

    app(StartAutofix::class)->handle($version);

    expect(Message::query()->where('role', MessageRole::User->value)->sole()->autofix_attempt)->toBe(2);
});

it('stops after two attempts', function (): void {
    Queue::fake([GenerateChangeJob::class]);

    expect(app(StartAutofix::class)->handle(Version::factory()->failedBuild()->create(['autofix_attempt' => 2])))->toBeNull();
    Queue::assertNothingPushed();
});

it('skips while another generation is in progress', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $version = Version::factory()->failedBuild()->create();
    Message::factory()->for($version->project)->pending()->create(['status' => MessageStatus::Running]);

    expect(app(StartAutofix::class)->handle($version))->toBeNull();
    Queue::assertNothingPushed();
});

it('skips when the user who caused the version spent the daily quota', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $user = User::factory()->create(['daily_token_limit' => 10]);
    TokenUsage::factory()->for($user)->create(['input_tokens' => 10]);
    $version = Version::factory()->failedBuild()->create(['created_by' => $user->id]);

    expect(app(StartAutofix::class)->handle($version))->toBeNull();
    Queue::assertNothingPushed();
});

it('ignores versions whose build did not fail', function (): void {
    Queue::fake([GenerateChangeJob::class]);

    expect(app(StartAutofix::class)->handle(Version::factory()->create()))->toBeNull();
});
