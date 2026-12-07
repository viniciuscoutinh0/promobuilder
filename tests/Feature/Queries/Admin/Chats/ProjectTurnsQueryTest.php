<?php

declare(strict_types=1);

use App\Models\Message;
use App\Models\Project;
use App\Queries\Admin\Chats\ProjectTurnsQuery;

it('lists the turns of one project, oldest first', function (): void {
    $project = Project::factory()->create();
    $first = Message::factory()->for($project)->assistant()->create();
    Message::factory()->assistant()->create();
    $second = Message::factory()->for($project)->assistant()->create();

    expect(app(ProjectTurnsQuery::class)->handle($project->id)->modelKeys())->toBe([$first->id, $second->id]);
});
