<?php

declare(strict_types=1);

use App\Actions\Chat\CancelInterview;
use App\Enums\MessageStatus;
use App\Models\Message;
use App\Models\Project;
use App\Queries\Chat\OpenQuestionRoundQuery;

it('closes the open round without building anything', function (): void {
    $project = Project::factory()->create();
    $round = Message::factory()->for($project)->assistant()->create(['questions' => [['id' => 'q1', 'title' => 'Quem usa?', 'type' => 'single', 'options' => []]]]);

    app(CancelInterview::class)->handle($round);

    expect($round->refresh()->status)->toBe(MessageStatus::Cancelled)
        ->and(app(OpenQuestionRoundQuery::class)->handle($project))->toBeNull()
        ->and($project->messages()->count())->toBe(1)
        ->and($project->versions()->count())->toBe(0);
});

it('leaves an answer without questions alone', function (): void {
    $answer = Message::factory()->assistant()->create(['content' => 'Pronto.']);

    app(CancelInterview::class)->handle($answer);

    expect($answer->refresh()->status)->toBe(MessageStatus::Completed);
});
