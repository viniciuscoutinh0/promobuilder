<?php

declare(strict_types=1);

use App\Actions\Assessments\StartAssessment;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Exceptions\Assessments\AssessmentConcluded;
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

it('refuses a second assessment once one concluded a level with its trail', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $concluded = AiAssessment::factory()->withTrail()->create();

    expect(fn () => app(StartAssessment::class)->handle($concluded->user))->toThrow(AssessmentConcluded::class)
        ->and(AiAssessment::query()->count())->toBe(1);
    Queue::assertNothingPushed();
});

it('starts again after a conclusion whose search failed, so the person gets a trail', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $withoutVideos = AiAssessment::factory()->finished()->create(['videos' => []]);

    expect(app(StartAssessment::class)->handle($withoutVideos->user)->id)->not->toBe($withoutVideos->id);
});

it('starts again after an assessment that ended without a level, keeping the old one', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $ended = AiAssessment::factory()->create(['finished_at' => now()]);

    $assessment = app(StartAssessment::class)->handle($ended->user);

    expect($assessment->id)->not->toBe($ended->id)
        ->and($assessment->isFinished())->toBeFalse()
        ->and($ended->fresh())->not->toBeNull();
});

it('returns the open assessment instead of starting another', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $open = AiAssessment::factory()->create();

    expect(app(StartAssessment::class)->handle($open->user)->id)->toBe($open->id)
        ->and(AiAssessment::query()->count())->toBe(1);
    Queue::assertNothingPushed();
});
