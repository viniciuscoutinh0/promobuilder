<?php

declare(strict_types=1);

use App\Enums\MessageRole;
use App\Models\Message;
use App\Models\Version;
use App\Queries\Skills\VersionRequestSkillsQuery;

it('finds the skills of the request answered by the version', function (): void {
    $version = Version::factory()->create();
    $project = $version->project;
    Message::factory()->for($project)->create(['role' => MessageRole::User, 'skills' => [7]]);
    Message::factory()->for($project)->create(['role' => MessageRole::User, 'skills' => [3, 4]]);
    $answer = Message::factory()->for($project)->assistant()->create();
    Message::factory()->for($project)->create(['role' => MessageRole::User, 'skills' => [9]]);
    $version->update(['message_id' => $answer->id]);

    expect(app(VersionRequestSkillsQuery::class)->handle($version->refresh()))->toBe([3, 4]);
});

it('finds none for a version no answer committed', function (): void {
    expect(app(VersionRequestSkillsQuery::class)->handle(Version::factory()->create(['message_id' => null])))->toBe([]);
});
