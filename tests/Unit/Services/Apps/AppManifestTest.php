<?php

declare(strict_types=1);

use App\Enums\TableAccess;
use App\Exceptions\Apps\InvalidAppManifest;
use App\Services\Apps\AppManifest;

it('reads the tables and their access rules', function (): void {
    $manifest = AppManifest::fromJson('{"tables": {"tasks": {"access": "per-user"}, "products": {"access": "shared"}, "ufs": {"access": "read-only"}}}');

    expect($manifest->access('tasks'))->toBe(TableAccess::PerUser)
        ->and($manifest->access('products'))->toBe(TableAccess::Shared)
        ->and($manifest->access('ufs'))->toBe(TableAccess::ReadOnly)
        ->and($manifest->access('missing'))->toBeNull()
        ->and($manifest->perUserTables())->toBe(['tasks'])
        ->and($manifest->toArray())->toBe(['tables' => ['tasks' => ['access' => 'per-user'], 'products' => ['access' => 'shared'], 'ufs' => ['access' => 'read-only']], 'queries' => []]);
});

it('carries the compiled project queries', function (): void {
    $manifest = AppManifest::fromJson('{"tables": {}}')->withQueries(['abertas' => ['sql' => 'SELECT 1', 'params' => ['done']]]);

    expect(AppManifest::fromArray($manifest->toArray())->query('abertas'))->toBe(['sql' => 'SELECT 1', 'params' => ['done']])
        ->and($manifest->query('nada'))->toBeNull();
});

it('reads manifests stored before tables existed as empty', function (): void {
    expect(AppManifest::fromArray(['collections' => ['tasks' => ['access' => 'shared']]])->toArray())->toBe(['tables' => [], 'queries' => []]);
});

it('rejects the old collections key with a hint', function (): void {
    expect(fn () => AppManifest::fromJson('{"collections": {"tasks": {"access": "shared"}}}'))
        ->toThrow(InvalidAppManifest::class, 'tables');
});

it('treats a project without a manifest as having no tables', function (): void {
    expect(AppManifest::fromJson(null)->toArray())->toBe(['tables' => [], 'queries' => []])
        ->and(AppManifest::fromArray(null)->access('tasks'))->toBeNull();
});

it('round trips through the stored array', function (): void {
    $stored = AppManifest::fromJson('{"tables": {"notes": {"access": "per-user"}}}')->toArray();

    expect(AppManifest::fromArray($stored)->access('notes'))->toBe(TableAccess::PerUser);
});

it('rejects invalid manifests with a message for the agent', function (string $json, string $message): void {
    expect(fn () => AppManifest::fromJson($json))->toThrow(InvalidAppManifest::class, $message);
})->with([
    'not json' => ['{tables', 'not valid JSON'],
    'not an object' => ['[]', 'must be a JSON object'],
    'tables not an object' => ['{"tables": ["tasks"]}', '"tables" must be an object'],
    'bad name' => ['{"tables": {"Bad-Name": {"access": "shared"}}}', 'Invalid table name "Bad-Name"'],
    'missing access' => ['{"tables": {"tasks": {}}}', 'Table "tasks" needs "access"'],
    'unknown access' => ['{"tables": {"tasks": {"access": "public"}}}', 'Table "tasks" needs "access"'],
    'reserved name' => ['{"tables": {"_migrations": {"access": "shared"}}}', 'Invalid table name'],
]);

it('limits the number of tables', function (): void {
    $tables = collect(range(1, 51))->mapWithKeys(fn (int $i): array => ["c{$i}" => ['access' => 'shared']]);

    expect(fn () => AppManifest::fromJson(json_encode(['tables' => $tables])))
        ->toThrow(InvalidAppManifest::class, 'at most 50 tables');
});

it('rejects a collection name with a trailing newline', function (): void {
    expect(fn () => AppManifest::fromJson('{"tables": {"tasks\n": {"access": "shared"}}}'))
        ->toThrow(InvalidAppManifest::class, 'Invalid table name');
});
