<?php

declare(strict_types=1);

use App\Actions\Assessments\AnswerAssessmentQuestion;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Exceptions\Assessments\AssessmentBusy;
use App\Exceptions\Assessments\AssessmentFinished;
use App\Jobs\RunAssessmentTurnJob;
use App\Models\AiAssessment;
use App\Models\AiAssessmentMessage;
use Illuminate\Support\Facades\Queue;

it('records the answer and queues the agent\'s next turn', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $assessment = AiAssessment::factory()->create();
    AiAssessmentMessage::factory()->for($assessment, 'assessment')->question()->create();

    $turn = app(AnswerAssessmentQuestion::class)->handle($assessment, 'Às vezes');

    expect($assessment->messages()->orderBy('id')->get()->map(fn (AiAssessmentMessage $message): array => [$message->role, $message->status])->all())
        ->toBe([
            [MessageRole::Assistant, MessageStatus::Completed],
            [MessageRole::User, MessageStatus::Completed],
            [MessageRole::Assistant, MessageStatus::Pending],
        ])
        ->and($assessment->messages()->where('role', MessageRole::User->value)->sole()->content)->toBe('Às vezes');
    Queue::assertPushed(RunAssessmentTurnJob::class, fn (RunAssessmentTurnJob $job): bool => $job->answerId === $turn->id);
});

it('refuses an answer while the agent is still preparing its turn', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $assessment = AiAssessment::factory()->create();
    AiAssessmentMessage::factory()->for($assessment, 'assessment')->pending()->create();

    expect(fn () => app(AnswerAssessmentQuestion::class)->handle($assessment, 'Oi'))->toThrow(AssessmentBusy::class);
    Queue::assertNothingPushed();
});

it('refuses an answer to a finished assessment', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $assessment = AiAssessment::factory()->finished()->create();

    expect(fn () => app(AnswerAssessmentQuestion::class)->handle($assessment, 'Oi'))->toThrow(AssessmentFinished::class);
    Queue::assertNothingPushed();
});
