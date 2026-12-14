<?php

declare(strict_types=1);

use App\Models\DataGrant;
use App\Models\Dataset;
use App\Models\DbConnection;
use App\Queries\Admin\PendingGrantsCountQuery;

it('counts only the access requests that wait for a decision', function (): void {
    DataGrant::factory()->count(2)->create();
    DataGrant::factory()->approved()->create();
    DataGrant::factory()->rejected()->create();

    expect(app(PendingGrantsCountQuery::class)->handle())->toBe(2);
});

it('leaves out requests for a source switched off or removed', function (): void {
    DataGrant::factory()->create(['grantable_id' => Dataset::factory()->create(['is_active' => false])->id]);
    DataGrant::factory()->create(['grantable_id' => Dataset::factory()->for(DbConnection::factory()->inactive(), 'connection')->create()->id]);
    DataGrant::factory()->create(['grantable_id' => 999_999]);
    DataGrant::factory()->create();

    expect(app(PendingGrantsCountQuery::class)->handle())->toBe(1);
});
