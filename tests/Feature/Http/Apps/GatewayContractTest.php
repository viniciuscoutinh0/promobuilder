<?php

declare(strict_types=1);

use App\Actions\Publishing\PublishVersion;
use App\Data\AppData\AppMigrationData;
use App\Enums\AppEnvironment;
use App\Models\DataGrant;
use App\Models\Dataset;
use App\Models\DbConnection;
use App\Models\Project;
use App\Models\Version;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppMigrator;
use Illuminate\Support\Facades\Process;

// The template's in-memory gateway (promobuilder-fake.ts) must answer the SDK like the real one:
// every scenario of tests/Fixtures/gateway-contract/scenarios.json runs against both.

/**
 * @return array{seed: array{roles: array<string, string>, tableRules: array<string, array<string, mixed>>, tables: array<string, list<array<string, mixed>>>, datasets: array{produtos: list<array<string, mixed>>}}, scenarios: list<array<string, mixed>>}
 */
function gatewayContract(): array
{
    return json_decode((string) file_get_contents(dirname(__DIR__, 3).'/Fixtures/gateway-contract/scenarios.json'), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * The fake's answer to every scenario, and the headers the template's real SDK sends.
 *
 * @return array{answers: array<string, array{status: int, body: mixed}>, sdkHeaders: array<string, string>}
 */
function templateRun(): array
{
    static $run = null;

    if ($run === null) {
        $result = Process::path(base_path())->run(['node', 'tests/Fixtures/gateway-contract/run-fake.mjs']);
        expect($result->successful())->toBeTrue($result->errorOutput());
        $run = json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR);
    }

    return $run;
}

/**
 * A rows answer as the fixture writes it: no timestamps, owner_id and updated_by "me" for the signed-in user;
 * errors reduced to their code.
 */
function contractShape(int $status, mixed $body, int $userId): mixed
{
    if ($body === null || $body === '') {
        return null;
    }

    if ($status >= 400) {
        return ['error' => ['code' => $body['error']['code'] ?? null]];
    }

    $row = function (array $row) use ($userId): array {
        unset($row['created_at'], $row['updated_at']);

        foreach (['owner_id', 'updated_by'] as $column) {
            if (array_key_exists($column, $row) && $row[$column] === $userId) {
                $row[$column] = 'me';
            }
        }

        return $row;
    };

    return is_array($body['data'] ?? null) && isset($body['page'])
        ? [...$body, 'data' => array_map($row, $body['data'])]
        : $row($body);
}

/**
 * A project whose build declares the seeded roles and tables (shared unless their rules say otherwise) and
 * that holds the seeded datasets. Its owner, the signed-in user, owns every seeded row without an owner_id.
 */
function contractProject(array $seed): Project
{
    $project = Project::factory()->create();
    $tables = [];

    foreach (array_keys($seed['tables']) as $table) {
        $tables[$table] = ['access' => 'shared', ...$seed['tableRules'][$table] ?? []];
    }

    Version::factory()->for($project)->create(['number' => 1, 'app_config' => ['roles' => $seed['roles'], 'tables' => $tables, 'queries' => []]]);

    $db = app(AppDatabase::class)->connect($project, AppEnvironment::Preview);
    app(AppMigrator::class)->migrate($db, [AppMigrationData::fromFile('001_tables.sql', 'CREATE TABLE products (id INTEGER PRIMARY KEY, owner_id INTEGER, '
        .'name TEXT NOT NULL, price INTEGER, active INTEGER, tags TEXT, note TEXT, created_at TEXT, updated_at TEXT) STRICT; '
        .'CREATE TABLE requests (id INTEGER PRIMARY KEY, owner_id INTEGER, updated_by INTEGER, title TEXT NOT NULL, status TEXT, '
        .'created_at TEXT, updated_at TEXT) STRICT; '
        .'CREATE TABLE tickets (id INTEGER PRIMARY KEY, owner_id INTEGER, updated_by INTEGER, title TEXT NOT NULL, created_at TEXT, updated_at TEXT) STRICT;')]);

    foreach ($seed['tables'] as $table => $rows) {
        foreach ($rows as $row) {
            $row = ['owner_id' => $project->owner->id, ...$row, 'created_at' => '2026-01-01', 'updated_at' => '2026-01-01'];
            $db->prepare(sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, implode(', ', array_keys($row)), implode(', ', array_fill(0, count($row), '?'))))
                ->execute(array_values($row));
        }
    }

    $house = temporaryFile('contract-house-');
    $pdo = new PDO('sqlite:'.$house);
    $pdo->exec('create table produtos (id integer primary key, nome text, preco numeric)');
    $statement = $pdo->prepare('insert into produtos (id, nome, preco) values (?, ?, ?)');

    foreach ($seed['datasets']['produtos'] as $row) {
        $statement->execute([$row['id'], $row['nome'], $row['preco']]);
    }

    $dataset = Dataset::factory()->for(DbConnection::factory()->sqlite($house)->create(), 'connection')->create([
        'name' => 'produtos',
        'source' => 'produtos',
        'columns' => [['name' => 'id', 'type' => 'integer'], ['name' => 'nome', 'type' => 'string'], ['name' => 'preco', 'type' => 'decimal']],
    ]);
    DataGrant::factory()->approved()->for($project->owner)->for($dataset, 'grantable')->create();

    $project->update(['source_app_id' => contractSourceApp($project, $seed)->id]);

    return $project;
}

/**
 * The app a deck reads through /source-app (ADR 0025), published by the contract project's owner with the
 * seeded source rows and queries. The source routes only check the deck's source_app_id, not its kind.
 */
function contractSourceApp(Project $project, array $seed): Project
{
    $app = Project::factory()->create(['owner_id' => $project->owner_id]);
    $queries = array_map(fn (array $rows): array => ['sql' => 'SELECT name FROM products ORDER BY id', 'params' => []], $seed['sourceQueries']);
    $version = Version::factory()->for($app)->create([
        'app_config' => ['tables' => ['products' => ['access' => 'shared']], 'queries' => $queries],
        'app_migrations' => [['name' => '001_products.sql', 'sql' => 'CREATE TABLE products (id INTEGER PRIMARY KEY, owner_id INTEGER, name TEXT, created_at TEXT, updated_at TEXT) STRICT;']],
    ]);
    app(PublishVersion::class)->handle($version, $project->owner);
    $db = app(AppDatabase::class)->connect($app, AppEnvironment::Production);

    foreach ($seed['sourceTables']['products'] as $row) {
        $db->prepare('INSERT INTO products (id, name) VALUES (?, ?)')->execute([$row['id'], $row['name']]);
    }

    return $app;
}

usesTemporaryAppDatabases();

it('answers the SDK the same in the gateway and in the template fake', function (array $scenario): void {
    $contract = gatewayContract();
    $project = contractProject($contract['seed']);
    $request = $scenario['request'];
    $query = array_map(fn (mixed $value): string => is_array($value) ? json_encode($value) : (string) $value, $request['query'] ?? []);
    $url = apiUrl($project, $request['path']).($query === [] ? '' : '?'.http_build_query($query));
    $expected = ['status' => $scenario['status'], 'body' => isset($scenario['code']) ? ['error' => ['code' => $scenario['code']]] : $scenario['body']];

    $response = asApp($project)->json($request['method'], $url, $request['body'] ?? []);

    expect(['status' => $response->status(), 'body' => contractShape($response->status(), $response->status() === 204 ? null : $response->json(), $project->owner->id)])
        ->toEqual($expected, 'gateway')
        ->and(templateRun()['answers'][$scenario['name']] ?? null)->toEqual($expected, 'promobuilder-fake.ts');
})->with(fn (): array => array_combine(
    array_column(gatewayContract()['scenarios'], 'name'),
    array_map(fn (array $scenario): array => [$scenario], gatewayContract()['scenarios']),
));

it('accepts the requests of the template SDK', function (): void {
    $project = contractProject(gatewayContract()['seed']);

    $this->withCredentials()->withUnencryptedCookie('pb_preview', previewToken($project))
        ->withHeaders(templateRun()['sdkHeaders'])
        ->get(apiUrl($project, '/me'))
        ->assertOk()
        ->assertJsonPath('id', $project->owner->id);
});
