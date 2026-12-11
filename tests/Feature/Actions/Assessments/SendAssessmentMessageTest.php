<?php

declare(strict_types=1);

use App\Actions\Assessments\SendAssessmentMessage;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Exceptions\Assessments\AssessmentBusy;
use App\Exceptions\Assessments\AssessmentFinished;
use App\Jobs\RunAssessmentTurnJob;
use App\Models\AiAssessment;
use App\Models\AiAssessmentMessage;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

it('opens an assessment with the first message and queues the answer', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $user = User::factory()->create();

    $answer = app(SendAssessmentMessage::class)->handle($user, 'Uso o ChatGPT às vezes.');

    $assessment = AiAssessment::query()->sole();
    expect($assessment->user_id)->toBe($user->id)
        ->and($assessment->messages()->orderBy('id')->get()->map(fn (AiAssessmentMessage $message): array => [$message->role, $message->status, $message->content])->all())
        ->toBe([
            [MessageRole::User, MessageStatus::Completed, 'Uso o ChatGPT às vezes.'],
            [MessageRole::Assistant, MessageStatus::Pending, ''],
        ])
        ->and($answer->status)->toBe(MessageStatus::Pending);
    Queue::assertPushed(RunAssessmentTurnJob::class, fn (RunAssessmentTurnJob $job): bool => $job->answerId === $answer->id);
});

it('continues the open assessment', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $assessment = AiAssessment::factory()->create();
    AiAssessmentMessage::factory()->for($assessment, 'assessment')->create();

    app(SendAssessmentMessage::class)->handle($assessment->user, 'Quero fazer apresentações.');

    expect(AiAssessment::query()->count())->toBe(1)
        ->and($assessment->messages()->count())->toBe(3);
});

it('refuses a message while the last one is still being answered', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $assessment = AiAssessment::factory()->create();
    AiAssessmentMessage::factory()->for($assessment, 'assessment')->pending()->create();

    expect(fn () => app(SendAssessmentMessage::class)->handle($assessment->user, 'Oi'))->toThrow(AssessmentBusy::class);
    Queue::assertNothingPushed();
});

it('refuses a message to a finished assessment', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $assessment = AiAssessment::factory()->finished()->create();

    expect(fn () => app(SendAssessmentMessage::class)->handle($assessment->user, 'Oi'))->toThrow(AssessmentFinished::class);
    Queue::assertNothingPushed();
});

it('fails an answer whose job died and accepts the new message', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $assessment = AiAssessment::factory()->create();
    $dead = AiAssessmentMessage::factory()->for($assessment, 'assessment')->pending()->create([
        'updated_at' => now()->subMinutes(SendAssessmentMessage::STALE_AFTER_MINUTES + 1),
    ]);

    app(SendAssessmentMessage::class)->handle($assessment->user, 'Oi de novo');

    expect($dead->refresh()->status)->toBe(MessageStatus::Failed);
    Queue::assertPushed(RunAssessmentTurnJob::class);
});
