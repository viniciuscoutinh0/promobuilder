<?php

declare(strict_types=1);

use App\Enums\MessageKind;
use App\Models\Message;
use App\Models\Project;
use App\Queries\Chat\InterviewForRequestQuery;

it('keeps interviewing in the planning mode until the round limit', function (int $roundsAsked, bool $allowed): void {
    $project = Project::factory()->create();
    $request = Message::factory()->for($project)->create(['plan_mode' => true]);
    for ($round = 0; $round < $roundsAsked; $round++) {
        Message::factory()->for($project)->questionRound()->create(['plan_mode' => true]);
        $request = Message::factory()->for($project)->create(['kind' => MessageKind::Answers, 'plan_mode' => true]);
    }

    $interview = app(InterviewForRequestQuery::class)->handle($request);

    expect($interview->planning)->toBeTrue()
        ->and($interview->round)->toBe($roundsAsked + 1)
        ->and($interview->allowed)->toBe($allowed);
})->with([
    'first round' => [0, true],
    'fifth round' => [4, true],
    'past the limit' => [5, false],
]);

it('asks one round outside the planning mode and none for answers, fixes or building from the spec', function (MessageKind $kind, bool $allowed): void {
    $request = Message::factory()->create(['kind' => $kind]);

    $interview = app(InterviewForRequestQuery::class)->handle($request);

    expect($interview->allowed)->toBe($allowed)->and($interview->planning)->toBeFalse();
})->with([
    'a request' => [MessageKind::Prompt, true],
    'answers' => [MessageKind::Answers, false],
    'an auto-fix' => [MessageKind::Autofix, false],
    'a runtime fix' => [MessageKind::RuntimeFix, false],
    'building from the spec' => [MessageKind::BuildSpec, false],
]);
