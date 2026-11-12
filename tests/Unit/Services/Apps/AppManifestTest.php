<?php

declare(strict_types=1);

use App\Enums\CollectionAccess;
use App\Exceptions\Apps\InvalidAppManifest;
use App\Services\Apps\AppManifest;

it('reads the collections and their access rules', function (): void {
    $manifest = AppManifest::fromJson('{"collections": {"tasks": {"access": "per-user"}, "products": {"access": "shared"}}}');

    expect($manifest->access('tasks'))->toBe(CollectionAccess::PerUser)
        ->and($manifest->access('products'))->toBe(CollectionAccess::Shared)
        ->and($manifest->access('missing'))->toBeNull()
        ->and($manifest->toArray())->toBe(['collections' => ['tasks' => ['access' => 'per-user'], 'products' => ['access' => 'shared']]]);
});

it('treats a project without a manifest as having no collections', function (): void {
    expect(AppManifest::fromJson(null)->toArray())->toBe(['collections' => []])
        ->and(AppManifest::fromArray(null)->access('tasks'))->toBeNull();
});

it('round trips through the stored array', function (): void {
    $stored = AppManifest::fromJson('{"collections": {"notes": {"access": "per-user"}}}')->toArray();

    expect(AppManifest::fromArray($stored)->access('notes'))->toBe(CollectionAccess::PerUser);
});

it('rejects invalid manifests with a message for the agent', function (string $json, string $message): void {
    expect(fn () => AppManifest::fromJson($json))->toThrow(InvalidAppManifest::class, $message);
})->with([
    'not json' => ['{collections', 'not valid JSON'],
    'not an object' => ['[]', 'must be a JSON object'],
    'collections not an object' => ['{"collections": ["tasks"]}', '"collections" must be an object'],
    'bad name' => ['{"collections": {"Bad-Name": {"access": "shared"}}}', 'Invalid collection name "Bad-Name"'],
    'missing access' => ['{"collections": {"tasks": {}}}', 'Collection "tasks" needs "access"'],
    'unknown access' => ['{"collections": {"tasks": {"access": "public"}}}', 'Collection "tasks" needs "access"'],
]);

it('limits the number of collections', function (): void {
    $collections = collect(range(1, 51))->mapWithKeys(fn (int $i): array => ["c{$i}" => ['access' => 'shared']]);

    expect(fn () => AppManifest::fromJson(json_encode(['collections' => $collections])))
        ->toThrow(InvalidAppManifest::class, 'at most 50 collections');
});

it('rejects a collection name with a trailing newline', function (): void {
    expect(fn () => AppManifest::fromJson('{"collections": {"tasks\n": {"access": "shared"}}}'))
        ->toThrow(InvalidAppManifest::class, 'Invalid collection name');
});
