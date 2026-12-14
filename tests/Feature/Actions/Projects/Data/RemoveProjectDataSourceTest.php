<?php

declare(strict_types=1);

use App\Actions\Projects\Data\RemoveProjectDataSource;
use App\Models\ProjectDataSource;

it('takes the source out of that project only', function (): void {
    $use = ProjectDataSource::factory()->create();
    $other = ProjectDataSource::factory()->for($use->grantable, 'grantable')->create();

    app(RemoveProjectDataSource::class)->handle($use->project, $use->grantable);

    expect(ProjectDataSource::query()->pluck('id')->all())->toBe([$other->id]);
});
