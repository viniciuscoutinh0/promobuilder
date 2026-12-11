<?php

declare(strict_types=1);

use App\Actions\Assessments\QueueAssessmentTurn;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Jobs\RunAssessmentTurnJob;
use App\Models\AiAssessment;
use Illuminate\Support\Facades\Queue;

it('adds a pending turn of the agent and queues it', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);

    $turn = app(QueueAssessmentTurn::class)->handle(AiAssessment::factory()->create());

    expect($turn->role)->toBe(MessageRole::Assistant)->and($turn->status)->toBe(MessageStatus::Pending);
    Queue::assertPushed(RunAssessmentTurnJob::class, fn (RunAssessmentTurnJob $job): bool => $job->answerId === $turn->id);
});
