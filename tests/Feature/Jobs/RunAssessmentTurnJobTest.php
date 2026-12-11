<?php

declare(strict_types=1);

use App\Actions\Assessments\RunAssessmentTurn;
use App\Enums\MessageStatus;
use App\Jobs\RunAssessmentTurnJob;
use App\Models\AiAssessmentMessage;

it('does nothing for a deleted answer', function (): void {
    (new RunAssessmentTurnJob(999))->handle(app(RunAssessmentTurn::class));

    expect(AiAssessmentMessage::query()->count())->toBe(0);
});

it('marks a still running answer as failed when the job fails', function (): void {
    $answer = AiAssessmentMessage::factory()->pending()->create(['status' => MessageStatus::Running]);

    (new RunAssessmentTurnJob($answer->id))->failed(new RuntimeException('timeout'));

    expect($answer->refresh()->status)->toBe(MessageStatus::Failed);
});
