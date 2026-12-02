<?php

declare(strict_types=1);

use App\Enums\SpecDraftState;
use App\Models\Message;
use App\Models\Project;
use App\Queries\Chat\PendingSpecDraftQuery;

it('finds the pending draft of the project', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->assistant()->create(['spec_state' => SpecDraftState::Superseded]);
    $pending = Message::factory()->for($project)->assistant()->create(['spec_state' => SpecDraftState::Pending]);
    Message::factory()->for(Project::factory())->assistant()->create(['spec_state' => SpecDraftState::Pending]);

    expect(app(PendingSpecDraftQuery::class)->handle($project)?->is($pending))->toBeTrue();
});

it('finds none once the draft was decided', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->assistant()->create(['spec_state' => SpecDraftState::Approved]);

    expect(app(PendingSpecDraftQuery::class)->handle($project))->toBeNull();
});
