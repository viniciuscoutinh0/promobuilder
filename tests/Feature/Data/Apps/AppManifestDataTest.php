<?php

declare(strict_types=1);

use App\Data\AppData\CompiledQueryData;
use App\Data\Apps\AppManifestData;
use App\Enums\TableAccess;
use App\Exceptions\AppData\InvalidAppManifest;

it('reads the tables and their access rules', function (): void {
    $manifest = AppManifestData::fromJson('{"tables": {"tasks": {"access": "per-user"}, "products": {"access": "shared"}, "ufs": {"access": "read-only"}}}');

    expect($manifest->access('tasks'))->toBe(TableAccess::PerUser)
        ->and($manifest->access('products'))->toBe(TableAccess::Shared)
        ->and($manifest->access('ufs'))->toBe(TableAccess::ReadOnly)
        ->and($manifest->access('missing'))->toBeNull()
        ->and($manifest->perUserTables())->toBe(['tasks'])
        ->and($manifest->toArray())->toBe(['tables' => ['tasks' => ['access' => 'per-user'], 'products' => ['access' => 'shared'], 'ufs' => ['access' => 'read-only']], 'queries' => [], 'roles' => []]);
});

it('carries the compiled project queries', function (): void {
    $manifest = AppManifestData::fromJson('{"tables": {}}')->withQueries(['abertas' => new CompiledQueryData('SELECT 1', ['done'])]);

    expect(AppManifestData::fromArray($manifest->toArray())->query('abertas'))->toEqual(new CompiledQueryData('SELECT 1', ['done']))
        ->and($manifest->queryParameters())->toBe(['abertas' => ['done']])
        ->and($manifest->query('nada'))->toBeNull();
});

it('points a "collections" key to "tables"', function (): void {
    expect(fn () => AppManifestData::fromJson('{"collections": {"tasks": {"access": "shared"}}}'))
        ->toThrow(InvalidAppManifest::class, 'tables');
});

it('treats a project without a manifest as having no tables', function (): void {
    expect(AppManifestData::fromJson(null)->toArray())->toBe(['tables' => [], 'queries' => [], 'roles' => []])
        ->and(AppManifestData::fromArray(null)->access('tasks'))->toBeNull();
});

it('rejects invalid manifests with a message for the agent', function (string $json, string $message): void {
    expect(fn () => AppManifestData::fromJson($json))->toThrow(InvalidAppManifest::class, $message);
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

    expect(fn () => AppManifestData::fromJson(json_encode(['tables' => $tables])))
        ->toThrow(InvalidAppManifest::class, 'at most 50 tables');
});

it('rejects a table name with a trailing newline', function (): void {
    expect(fn () => AppManifestData::fromJson('{"tables": {"tasks\n": {"access": "shared"}}}'))
        ->toThrow(InvalidAppManifest::class, 'Invalid table name');
});

it('reads the roles the app declares and keeps them through the version', function (): void {
    $manifest = AppManifestData::fromJson('{"tables": {}, "roles": {"aprovador": "Aprova as solicitações", "gestor_setor": "Gestor do setor"}}');

    expect($manifest->roles())->toBe(['aprovador' => 'Aprova as solicitações', 'gestor_setor' => 'Gestor do setor'])
        ->and($manifest->hasRole('aprovador'))->toBeTrue()
        ->and($manifest->hasRole('admin'))->toBeTrue()
        ->and($manifest->hasRole('gestor'))->toBeFalse()
        ->and(AppManifestData::fromArray($manifest->toArray())->roles())->toBe($manifest->roles());
});

it('rejects invalid roles with a message for the agent', function (string $json, string $message): void {
    expect(fn () => AppManifestData::fromJson($json))->toThrow(InvalidAppManifest::class, $message);
})->with([
    'roles not an object' => ['{"roles": ["aprovador"]}', '"roles" must be an object'],
    'bad name' => ['{"roles": {"Aprovador": "x"}}', 'Invalid role name "Aprovador"'],
    'reserved admin' => ['{"roles": {"admin": "x"}}', '"admin" is built in'],
    'no description' => ['{"roles": {"aprovador": ""}}', 'Role "aprovador" needs a description'],
    'too long description' => ['{"roles": {"aprovador": "'.str_repeat('x', 201).'"}}', 'Role "aprovador" needs a description'],
]);

it('limits the number of roles', function (): void {
    $roles = collect(range(1, 21))->mapWithKeys(fn (int $i): array => ["r{$i}" => 'Papel']);

    expect(fn () => AppManifestData::fromJson(json_encode(['roles' => $roles])))
        ->toThrow(InvalidAppManifest::class, 'at most 20 roles');
});

it('reads which roles manage a per-user table and the columns only they write', function (): void {
    $manifest = AppManifestData::fromJson('{"roles": {"aprovador": "TI", "gestor": "Gestor"}, "tables": {
        "solicitacoes": {"access": "per-user", "managedBy": "aprovador", "managerColumns": ["status", "parecer"]},
        "notas": {"access": "per-user", "managedBy": ["aprovador", "gestor"]},
        "tarefas": {"access": "per-user"}}}');

    expect($manifest->table('solicitacoes')->toArray()['managedBy'])->toBe(['aprovador'])
        ->and($manifest->table('solicitacoes')->managerColumns)->toBe(['status', 'parecer'])
        ->and($manifest->table('notas')->toArray()['managedBy'])->toBe(['aprovador', 'gestor'])
        ->and($manifest->table('tarefas')->managedBy)->toBe([])
        ->and(AppManifestData::fromArray($manifest->toArray())->table('solicitacoes'))->toEqual($manifest->table('solicitacoes'))
        ->and($manifest->toArray()['tables']['tarefas'])->toBe(['access' => 'per-user']);
});

it('rejects table rules that name what the app does not have', function (string $tables, string $message): void {
    expect(fn () => AppManifestData::fromJson('{"roles": {"aprovador": "TI"}, "tables": '.$tables.'}'))
        ->toThrow(InvalidAppManifest::class, $message);
})->with([
    'undeclared role' => ['{"t": {"access": "per-user", "managedBy": "gestor"}}', 'Table "t" is managed by "gestor"'],
    'columns without managers' => ['{"t": {"access": "per-user", "managerColumns": ["status"]}}', 'Table "t" has "managerColumns" but no "managedBy"'],
    'system column' => ['{"t": {"access": "per-user", "managedBy": "aprovador", "managerColumns": ["owner_id"]}}', '"owner_id" is filled by the platform'],
    'bad column' => ['{"t": {"access": "per-user", "managedBy": "aprovador", "managerColumns": ["Status"]}}', 'Invalid column name "Status"'],
    'shared without columns' => ['{"t": {"access": "shared", "managedBy": "aprovador"}}', 'a "shared" table already lets everyone change every row'],
    'read-only' => ['{"t": {"access": "read-only", "managedBy": "aprovador"}}', '"read-only" table cannot be managed'],
    'not a list' => ['{"t": {"access": "per-user", "managedBy": "aprovador", "managerColumns": "status"}}', '"managerColumns" must be a list'],
]);

it('takes an empty list of roles or tables as none', function (): void {
    $manifest = AppManifestData::fromJson('{"tables": [], "roles": []}');

    expect($manifest->tableNames())->toBe([])->and($manifest->roles())->toBe([]);
});

it('refuses a role name too long to be assigned', function (): void {
    expect(fn () => AppManifestData::fromJson('{"roles": {"'.str_repeat('a', 41).'": "x"}}'))
        ->toThrow(InvalidAppManifest::class, 'up to 40');
});

it('lets the built-in admin role manage a table', function (): void {
    $manifest = AppManifestData::fromJson('{"tables": {"t": {"access": "per-user", "managedBy": "admin", "managerColumns": ["status"]}}}');

    expect($manifest->table('t')->toArray()['managedBy'])->toBe(['admin']);
});

it('keeps updated_by out of the manager columns', function (): void {
    expect(fn () => AppManifestData::fromJson('{"roles": {"ti": "TI"}, "tables": {"t": {"access": "per-user", "managedBy": "ti", "managerColumns": ["updated_by"]}}}'))
        ->toThrow(InvalidAppManifest::class, '"updated_by" is filled by the platform');
});

it('reserves columns of a shared table for a role', function (): void {
    $manifest = AppManifestData::fromJson('{"roles": {"gerente": "Gerente"}, "tables": {"precos": {"access": "shared", "managedBy": "gerente", "managerColumns": ["preco"]}}}');

    expect($manifest->table('precos')->managerColumns)->toBe(['preco']);
});

it('reads managers limited by a column of the row', function (): void {
    $json = '{"roles": {"gestor": "Gestor do setor", "ti": "TI"}, "tables": {"solicitacoes": {"access": "per-user", "managerColumns": ["status"], "managedBy": [
        "ti",
        {"role": "gestor", "match": {"setor": "user.department"}},
        {"role": "gestor", "match": {"regiao": "scope.regiao"}},
        {"match": {"gestor_email": "user.email"}}]}}}';
    $rules = AppManifestData::fromJson($json)->table('solicitacoes');

    expect($rules->toArray()['managedBy'])->toBe([
        'ti',
        ['role' => 'gestor', 'match' => ['setor' => 'user.department']],
        ['role' => 'gestor', 'match' => ['regiao' => 'scope.regiao']],
        ['match' => ['gestor_email' => 'user.email']],
    ])
        ->and(AppManifestData::fromArray(AppManifestData::fromJson($json)->toArray())->table('solicitacoes'))->toEqual($rules);
});

it('rejects managers whose condition cannot work', function (string $entry, string $message): void {
    expect(fn () => AppManifestData::fromJson('{"roles": {"gestor": "G"}, "tables": {"t": {"access": "per-user", "managedBy": ['.$entry.']}}}'))
        ->toThrow(InvalidAppManifest::class, $message);
})->with([
    'empty entry' => ['{}', 'needs "role", "match" or both'],
    'unknown profile field' => ['{"match": {"setor": "user.setor"}}', '"user.setor" is not in the profile'],
    'scope without role' => ['{"match": {"setor": "scope.setor"}}', '"scope.setor" needs a "role"'],
    'bad source' => ['{"role": "gestor", "match": {"setor": "Compras"}}', 'use "user.<field>" or "scope.<key>"'],
    'system column' => ['{"role": "gestor", "match": {"owner_id": "user.email"}}', '"owner_id" is filled by the platform'],
    'empty match' => ['{"role": "gestor", "match": {}}', '"match" needs at least one column'],
]);

it('reads who only views every row or the rows they match', function (): void {
    $rules = AppManifestData::fromJson('{"roles": {"ti": "TI"}, "tables": {"pedidos": {"access": "per-user",
        "viewedBy": ["ti", {"match": {"gestor_email": "user.email"}}]}}}')->table('pedidos');

    expect($rules->toArray())->toBe(['access' => 'per-user', 'viewedBy' => ['ti', ['match' => ['gestor_email' => 'user.email']]]]);
});

it('takes viewedBy only on per-user tables, which are the ones that hide rows', function (): void {
    expect(fn () => AppManifestData::fromJson('{"roles": {"ti": "TI"}, "tables": {"t": {"access": "shared", "viewedBy": "ti"}}}'))
        ->toThrow(InvalidAppManifest::class, '"viewedBy" only works on "per-user" tables');
});
