<?php

declare(strict_types=1);

use App\Models\ProjectDataGrant;
use App\Models\User;

it('shows admins how many data access requests wait for them', function (): void {
    ProjectDataGrant::factory()->count(2)->create();
    ProjectDataGrant::factory()->approved()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('projects.index'))
        ->assertSeeHtml('data-pending-grants="2"');
});

it('shows no request count when nothing waits or to people who are not admins', function (): void {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('projects.index'))
        ->assertDontSeeHtml('data-pending-grants');

    ProjectDataGrant::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('projects.index'))
        ->assertDontSeeHtml('data-pending-grants');
});
