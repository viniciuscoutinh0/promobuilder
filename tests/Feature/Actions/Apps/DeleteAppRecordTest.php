<?php

declare(strict_types=1);

use App\Actions\Apps\DeleteAppRecord;
use App\Data\Apps\AppCollectionData;
use App\Enums\AppEnvironment;
use App\Enums\CollectionAccess;
use App\Exceptions\Apps\AppRecordNotFound;
use App\Models\AppRecord;
use App\Models\User;

it('deletes the record of the user', function (): void {
    $record = AppRecord::factory()->create();
    $collection = new AppCollectionData($record->project_id, AppEnvironment::Preview, $record->collection, CollectionAccess::PerUser, $record->owner_id);

    app(DeleteAppRecord::class)->handle($collection, $record->id);

    expect(AppRecord::query()->count())->toBe(0);
});

it('does not delete records of another user in a per-user collection', function (): void {
    $record = AppRecord::factory()->create();
    $collection = new AppCollectionData($record->project_id, AppEnvironment::Preview, $record->collection, CollectionAccess::PerUser, User::factory()->create()->id);

    expect(fn () => app(DeleteAppRecord::class)->handle($collection, $record->id))->toThrow(AppRecordNotFound::class);
    expect(AppRecord::query()->count())->toBe(1);
});
