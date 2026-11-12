<?php

declare(strict_types=1);

use App\Actions\Apps\CreateAppRecord;
use App\Data\Apps\AppCollectionData;
use App\Enums\AppEnvironment;
use App\Enums\CollectionAccess;
use App\Exceptions\Apps\AppCollectionFull;
use App\Models\AppRecord;
use App\Models\Project;
use App\Models\User;

function tasksCollection(Project $project, CollectionAccess $access = CollectionAccess::PerUser, ?int $userId = null): AppCollectionData
{
    return new AppCollectionData($project->id, AppEnvironment::Preview, 'tasks', $access, $userId ?? $project->owner_id);
}

it('stores the record for the user in the collection', function (): void {
    $project = Project::factory()->create();

    $record = app(CreateAppRecord::class)->handle(tasksCollection($project), ['title' => 'Comprar', 'done' => false]);

    expect($record->refresh())
        ->project_id->toBe($project->id)
        ->environment->toBe(AppEnvironment::Preview)
        ->collection->toBe('tasks')
        ->owner_id->toBe($project->owner_id)
        ->data->toBe(['title' => 'Comprar', 'done' => false])
        ->and($record->id)->toMatch('/^[0-9a-z]{26}$/');
});

it('drops the fields the platform manages', function (): void {
    $project = Project::factory()->create();

    $record = app(CreateAppRecord::class)->handle(tasksCollection($project), [
        'id' => 'forged', 'createdAt' => 'x', 'updatedAt' => 'y', 'ownerId' => 99, 'title' => 'ok',
    ]);

    expect($record->data)->toBe(['title' => 'ok']);
});

it('refuses new records when the collection is full', function (): void {
    config()->set('promobuilder.apps.max_records_per_collection', 2);
    $project = Project::factory()->create();
    AppRecord::factory()->for($project)->count(2)->create(['collection' => 'tasks', 'owner_id' => null]);

    expect(fn () => app(CreateAppRecord::class)->handle(tasksCollection($project, CollectionAccess::Shared), ['a' => 1]))
        ->toThrow(AppCollectionFull::class);
});

it('caps each owner separately in a per-user collection', function (): void {
    config()->set('promobuilder.apps.max_records_per_collection', 1);
    $project = Project::factory()->create();
    AppRecord::factory()->for($project)->create(['collection' => 'tasks', 'owner_id' => $project->owner_id]);
    $other = User::factory()->create();

    $record = app(CreateAppRecord::class)->handle(tasksCollection($project, CollectionAccess::PerUser, $other->id), ['a' => 1]);

    expect($record->owner_id)->toBe($other->id);
    expect(fn () => app(CreateAppRecord::class)->handle(tasksCollection($project), ['a' => 1]))->toThrow(AppCollectionFull::class);
});
