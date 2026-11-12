<?php

declare(strict_types=1);

use App\Data\Apps\AppCollectionData;
use App\Data\Apps\AppRecordFilterData;
use App\Enums\AppEnvironment;
use App\Enums\CollectionAccess;
use App\Models\AppRecord;
use App\Models\Project;
use App\Models\User;
use App\Queries\Apps\AppRecordsQuery;

function listRecords(AppCollectionData $collection, AppRecordFilterData $filter = new AppRecordFilterData): array
{
    $page = app(AppRecordsQuery::class)->handle($collection, $filter);

    return [$page->records->map(fn (AppRecord $record): mixed => $record->data['n'] ?? null)->all(), $page->hasMore];
}

it('lists only the records of the collection, project and environment', function (): void {
    $project = Project::factory()->create();
    $user = $project->owner;
    AppRecord::factory()->for($project)->create(['collection' => 'tasks', 'owner_id' => $user->id, 'data' => ['n' => 1]]);
    AppRecord::factory()->for($project)->create(['collection' => 'notes', 'owner_id' => $user->id, 'data' => ['n' => 2]]);
    AppRecord::factory()->for($project)->create(['collection' => 'tasks', 'owner_id' => $user->id, 'environment' => AppEnvironment::Production, 'data' => ['n' => 3]]);
    AppRecord::factory()->create(['collection' => 'tasks', 'owner_id' => $user->id, 'data' => ['n' => 4]]);

    $collection = new AppCollectionData($project->id, AppEnvironment::Preview, 'tasks', CollectionAccess::Shared, $user->id);

    expect(listRecords($collection))->toBe([[1], false]);
});

it('shows each user only their own records in a per-user collection', function (): void {
    $project = Project::factory()->create();
    $other = User::factory()->create();
    AppRecord::factory()->for($project)->create(['collection' => 'tasks', 'owner_id' => $project->owner_id, 'data' => ['n' => 1]]);
    AppRecord::factory()->for($project)->create(['collection' => 'tasks', 'owner_id' => $other->id, 'data' => ['n' => 2]]);

    $mine = new AppCollectionData($project->id, AppEnvironment::Preview, 'tasks', CollectionAccess::PerUser, $project->owner_id);
    $shared = new AppCollectionData($project->id, AppEnvironment::Preview, 'tasks', CollectionAccess::Shared, $project->owner_id);

    expect(listRecords($mine)[0])->toBe([1])
        ->and(listRecords($shared)[0])->toEqualCanonicalizing([1, 2]);
});

it('filters by field equality', function (): void {
    $project = Project::factory()->create();
    foreach ([['n' => 1, 'status' => 'open', 'rank' => 2], ['n' => 2, 'status' => 'done', 'rank' => 2], ['n' => 3, 'status' => 'open', 'rank' => 5]] as $data) {
        AppRecord::factory()->for($project)->create(['collection' => 'tasks', 'data' => $data]);
    }
    $collection = new AppCollectionData($project->id, AppEnvironment::Preview, 'tasks', CollectionAccess::Shared, $project->owner_id);

    expect(listRecords($collection, new AppRecordFilterData(where: ['status' => 'open']))[0])->toEqualCanonicalizing([1, 3])
        ->and(listRecords($collection, new AppRecordFilterData(where: ['status' => 'open', 'rank' => 2]))[0])->toBe([1])
        ->and(listRecords($collection, new AppRecordFilterData(where: ['missing' => null]))[0])->toHaveCount(3);
});

it('orders by creation and paginates', function (): void {
    $project = Project::factory()->create();
    foreach (range(1, 5) as $n) {
        $this->travel($n)->minutes();
        AppRecord::factory()->for($project)->create(['collection' => 'tasks', 'data' => ['n' => $n]]);
    }
    $collection = new AppCollectionData($project->id, AppEnvironment::Preview, 'tasks', CollectionAccess::Shared, $project->owner_id);

    expect(listRecords($collection, new AppRecordFilterData(perPage: 2)))->toBe([[5, 4], true])
        ->and(listRecords($collection, new AppRecordFilterData(page: 3, perPage: 2)))->toBe([[1], false])
        ->and(listRecords($collection, new AppRecordFilterData(direction: 'asc', perPage: 2)))->toBe([[1, 2], true]);
});

it('paginates the filtered records', function (): void {
    $project = Project::factory()->create();
    foreach (range(1, 6) as $n) {
        $this->travel($n)->minutes();
        AppRecord::factory()->for($project)->create(['collection' => 'tasks', 'data' => ['n' => $n, 'even' => $n % 2 === 0]]);
    }
    $collection = new AppCollectionData($project->id, AppEnvironment::Preview, 'tasks', CollectionAccess::Shared, $project->owner_id);

    expect(listRecords($collection, new AppRecordFilterData(where: ['even' => true], direction: 'asc', page: 2, perPage: 2)))->toBe([[6], false]);
});
