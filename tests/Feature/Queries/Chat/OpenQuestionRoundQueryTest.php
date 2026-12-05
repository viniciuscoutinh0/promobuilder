<?php

declare(strict_types=1);

use App\Enums\MessageStatus;
use App\Models\Message;
use App\Models\Project;
use App\Queries\Chat\OpenQuestionRoundQuery;

it('finds the open round only while nobody wrote after it', function (): void {
    $project = Project::factory()->create();
    $round = Message::factory()->for($project)->questionRound()->create();

    expect(app(OpenQuestionRoundQuery::class)->handle($project)?->id)->toBe($round->id);

    Message::factory()->for($project)->create(['content' => 'Na verdade, quero outra coisa.']);

    expect(app(OpenQuestionRoundQuery::class)->handle($project))->toBeNull();
});

it('does not count a cancelled round as open', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->questionRound()->create(['status' => MessageStatus::Cancelled]);

    expect(app(OpenQuestionRoundQuery::class)->handle($project))->toBeNull();
});
