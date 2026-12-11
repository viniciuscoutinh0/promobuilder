<?php

declare(strict_types=1);

use App\Actions\Assessments\RetryAssessmentTurn;
use App\Enums\MessageStatus;
use App\Exceptions\Assessments\AssessmentBusy;
use App\Exceptions\Assessments\NothingToRetry;
use App\Jobs\RunAssessmentTurnJob;
use App\Models\AiAssessment;
use App\Models\AiAssessmentMessage;
use Illuminate\Support\Facades\Queue;

it('runs a failed turn again', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $assessment = AiAssessment::factory()->create();
    $failed = AiAssessmentMessage::factory()->for($assessment, 'assessment')->pending()->create(['status' => MessageStatus::Failed]);

    $turn = app(RetryAssessmentTurn::class)->handle($assessment);

    expect($failed->fresh())->toBeNull()
        ->and($turn->status)->toBe(MessageStatus::Pending);
    Queue::assertPushed(RunAssessmentTurnJob::class);
});

it('runs again a turn whose job died', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $assessment = AiAssessment::factory()->create();
    AiAssessmentMessage::factory()->for($assessment, 'assessment')->pending()->create([
        'updated_at' => now()->subMinutes(AiAssessmentMessage::STALE_AFTER_MINUTES + 1),
    ]);

    app(RetryAssessmentTurn::class)->handle($assessment);

    expect($assessment->messages()->sole()->updated_at->isAfter(now()->subMinute()))->toBeTrue();
    Queue::assertPushed(RunAssessmentTurnJob::class);
});

it('does not run again a turn still in progress', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $assessment = AiAssessment::factory()->create();
    AiAssessmentMessage::factory()->for($assessment, 'assessment')->pending()->create();

    expect(fn () => app(RetryAssessmentTurn::class)->handle($assessment))->toThrow(AssessmentBusy::class);
});

it('has nothing to run again after a question', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $assessment = AiAssessment::factory()->create();
    AiAssessmentMessage::factory()->for($assessment, 'assessment')->question()->create();

    expect(fn () => app(RetryAssessmentTurn::class)->handle($assessment))->toThrow(NothingToRetry::class);
    Queue::assertNothingPushed();
});
