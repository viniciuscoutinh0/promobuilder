<?php

declare(strict_types=1);

use App\Models\ProjectDataGrant;
use App\Queries\Admin\PendingGrantsCountQuery;

it('counts only the access requests that wait for a decision', function (): void {
    ProjectDataGrant::factory()->count(2)->create();
    ProjectDataGrant::factory()->approved()->create();
    ProjectDataGrant::factory()->rejected()->create();

    expect(app(PendingGrantsCountQuery::class)->handle())->toBe(2);
});
