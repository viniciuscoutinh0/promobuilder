<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\User;
use App\Queries\Projects\ProjectLinksForUserQuery;

it('links only the projects of the person, most recently changed first', function (): void {
    $user = User::factory()->create();
    $older = Project::factory()->for($user, 'owner')->create(['updated_at' => now()->subDay()]);
    $newer = Project::factory()->for($user, 'owner')->create(['updated_at' => now()]);
    Project::factory()->create();

    $links = app(ProjectLinksForUserQuery::class)->handle($user);

    expect($links->pluck('id')->all())->toBe([$newer->id, $older->id])
        ->and($links->first()->relationLoaded('owner'))->toBeFalse();
});
