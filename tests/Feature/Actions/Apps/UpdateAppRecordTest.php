<?php

declare(strict_types=1);

use App\Actions\Apps\UpdateAppRecord;
use App\Data\Apps\AppCollectionData;
use App\Enums\AppEnvironment;
use App\Enums\CollectionAccess;
use App\Exceptions\Apps\AppRecordNotFound;
use App\Exceptions\Apps\AppRecordTooLarge;
use App\Models\AppRecord;
use App\Models\User;

function collectionOf(AppRecord $record, CollectionAccess $access, int $userId): AppCollectionData
{
    return new AppCollectionData($record->project_id, AppEnvironment::Preview, $record->collection, $access, $userId);
}

it('merges the new fields into the record', function (): void {
    $record = AppRecord::factory()->create(['data' => ['title' => 'A', 'done' => false]]);

    $updated = app(UpdateAppRecord::class)->handle(
        collectionOf($record, CollectionAccess::PerUser, $record->owner_id),
        $record->id,
        ['done' => true, 'id' => 'forged'],
    );

    expect($updated->refresh()->data)->toBe(['title' => 'A', 'done' => true]);
});

it('does not touch records of another user in a per-user collection', function (): void {
    $record = AppRecord::factory()->create(['data' => ['title' => 'A']]);
    $other = User::factory()->create();

    expect(fn () => app(UpdateAppRecord::class)->handle(collectionOf($record, CollectionAccess::PerUser, $other->id), $record->id, ['title' => 'B']))
        ->toThrow(AppRecordNotFound::class);
    expect($record->refresh()->data)->toBe(['title' => 'A']);
});

it('lets any user change records of a shared collection', function (): void {
    $record = AppRecord::factory()->create(['data' => ['title' => 'A']]);
    $other = User::factory()->create();

    app(UpdateAppRecord::class)->handle(collectionOf($record, CollectionAccess::Shared, $other->id), $record->id, ['title' => 'B']);

    expect($record->refresh()->data)->toBe(['title' => 'B']);
});

it('does not reach records of another environment', function (): void {
    $record = AppRecord::factory()->create(['environment' => AppEnvironment::Production]);

    expect(fn () => app(UpdateAppRecord::class)->handle(collectionOf($record, CollectionAccess::Shared, $record->owner_id), $record->id, ['x' => 1]))
        ->toThrow(AppRecordNotFound::class);
});

it('refuses patches that grow the record past the size cap', function (): void {
    config()->set('promobuilder.apps.max_record_bytes', 100);
    $record = AppRecord::factory()->create(['data' => ['a' => str_repeat('x', 60)]]);

    expect(fn () => app(UpdateAppRecord::class)->handle(collectionOf($record, CollectionAccess::Shared, $record->owner_id), $record->id, ['b' => str_repeat('y', 60)]))
        ->toThrow(AppRecordTooLarge::class);
});
