<?php

declare(strict_types=1);

use App\Actions\Assessments\StartAssessment;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Jobs\RunAssessmentTurnJob;
use App\Models\AiAssessment;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

it('starts an assessment with the agent\'s first question queued', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $user = User::factory()->create();

    $assessment = app(StartAssessment::class)->handle($user);

    $turn = $assessment->messages()->sole();
    expect($assessment->user_id)->toBe($user->id)
        ->and($turn->role)->toBe(MessageRole::Assistant)
        ->and($turn->status)->toBe(MessageStatus::Pending);
    Queue::assertPushed(RunAssessmentTurnJob::class, fn (RunAssessmentTurnJob $job): bool => $job->answerId === $turn->id);
});

it('starts a new assessment after a finished one, keeping the old one', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $finished = AiAssessment::factory()->finished()->create();

    $assessment = app(StartAssessment::class)->handle($finished->user);

    expect($assessment->id)->not->toBe($finished->id)
        ->and($assessment->isFinished())->toBeFalse()
        ->and($finished->fresh())->not->toBeNull();
});

it('returns the open assessment instead of starting another', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $open = AiAssessment::factory()->create();

    expect(app(StartAssessment::class)->handle($open->user)->id)->toBe($open->id)
        ->and(AiAssessment::query()->count())->toBe(1);
    Queue::assertNothingPushed();
});
