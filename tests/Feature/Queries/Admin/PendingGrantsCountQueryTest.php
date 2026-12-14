<?php

declare(strict_types=1);

use App\Models\DataGrant;
use App\Queries\Admin\PendingGrantsCountQuery;

it('counts only the access requests that wait for a decision', function (): void {
    DataGrant::factory()->count(2)->create();
    DataGrant::factory()->approved()->create();
    DataGrant::factory()->rejected()->create();

    expect(app(PendingGrantsCountQuery::class)->handle())->toBe(2);
});
