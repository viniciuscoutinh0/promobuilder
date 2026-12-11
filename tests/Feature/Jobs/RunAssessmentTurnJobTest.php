<?php

declare(strict_types=1);

use App\Actions\Assessments\RunAssessmentTurn;
use App\Enums\MessageStatus;
use App\Events\AssessmentUpdated;
use App\Jobs\RunAssessmentTurnJob;
use App\Models\AiAssessmentMessage;
use Illuminate\Support\Facades\Event;

it('does nothing for a deleted answer', function (): void {
    expect(fn () => (new RunAssessmentTurnJob(999))->handle(app(RunAssessmentTurn::class)))->not->toThrow(Throwable::class);
});

it('marks a still running answer as failed when the job fails', function (): void {
    $answer = AiAssessmentMessage::factory()->pending()->create(['status' => MessageStatus::Running]);

    (new RunAssessmentTurnJob($answer->id))->failed(new RuntimeException('timeout'));

    expect($answer->refresh()->status)->toBe(MessageStatus::Failed);
});

it('tells the page when the job fails', function (): void {
    Event::fake([AssessmentUpdated::class]);
    $answer = AiAssessmentMessage::factory()->pending()->create();

    (new RunAssessmentTurnJob($answer->id))->failed(new RuntimeException('timeout'));

    Event::assertDispatched(AssessmentUpdated::class, fn (AssessmentUpdated $event): bool => $event->update->status === MessageStatus::Failed);
});
