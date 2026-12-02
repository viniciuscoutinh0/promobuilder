<?php

declare(strict_types=1);

use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Models\Message;
use App\Models\Project;
use App\Queries\Skills\LatestRequestSkillsQuery;

it('takes the skills of the last typed request, skipping fixes and answers', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['role' => MessageRole::User, 'kind' => MessageKind::Prompt, 'skills' => [1]]);
    Message::factory()->for($project)->create(['role' => MessageRole::User, 'kind' => MessageKind::Prompt, 'skills' => [2, 3]]);
    Message::factory()->for($project)->create(['role' => MessageRole::User, 'kind' => MessageKind::Autofix, 'skills' => [4]]);

    expect(app(LatestRequestSkillsQuery::class)->handle($project))->toBe([2, 3])
        ->and(app(LatestRequestSkillsQuery::class)->handle(Project::factory()->create()))->toBe([]);
});
