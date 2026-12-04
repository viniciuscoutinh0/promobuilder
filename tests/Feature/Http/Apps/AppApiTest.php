<?php

declare(strict_types=1);

use App\Data\AppData\AppMigrationData;
use App\Enums\AppEnvironment;
use App\Enums\ProjectRole;
use App\Http\Middleware\AuthenticateAppRequest;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppMigrator;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->databasesPath = sys_get_temp_dir().'/promobuilder-db-'.uniqid();
    config()->set('promobuilder.app_databases.path', $this->databasesPath);
});

afterEach(function (): void {
    File::deleteDirectory($this->databasesPath);
});

const APP_SCHEMA = <<<'SQL'
    CREATE TABLE tasks (id INTEGER PRIMARY KEY, owner_id INTEGER, title TEXT NOT NULL, done INTEGER NOT NULL DEFAULT 0,
        due TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL) STRICT;
    CREATE TABLE products (id INTEGER PRIMARY KEY, owner_id INTEGER, name TEXT NOT NULL UNIQUE, price INTEGER,
        tags TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL) STRICT;
    CREATE TABLE ufs (id INTEGER PRIMARY KEY, owner_id INTEGER, sigla TEXT, created_at TEXT, updated_at TEXT) STRICT;
    INSERT INTO ufs (sigla, created_at, updated_at) VALUES ('SP', '2026-01-01', '2026-01-01');
    SQL;

/**
 * A project whose newest build declares tasks (per-user), products (shared) and ufs (read-only),
 * with its preview database migrated.
 */
function appWithTables(array $queries = []): Project
{
    $project = Project::factory()->create();
    Version::factory()->for($project)->create([
        'number' => 1,
        'app_config' => [
            'tables' => ['tasks' => ['access' => 'per-user'], 'products' => ['access' => 'shared'], 'ufs' => ['access' => 'read-only']],
            'queries' => $queries,
        ],
    ]);
    $db = app(AppDatabase::class)->connect($project, AppEnvironment::Preview);
    app(AppMigrator::class)->migrate($db, [AppMigrationData::fromFile('001_schema.sql', APP_SCHEMA)]);

    return $project;
}

function tablesUrl(Project $project, string $path): string
{
    return apiUrl($project, '/db/tables'.$path);
}

it('returns the signed in user', function (): void {
    $project = appWithTables();

    asApp($project)->getJson(apiUrl($project, '/me'))
        ->assertOk()
        ->assertExactJson(['id' => $project->owner->id, 'name' => $project->owner->name, 'email' => $project->owner->email]);
});

it('rejects requests without a valid preview session', function (): void {
    $project = appWithTables();

    $this->withHeaders(['X-PromoBuilder' => '1'])->getJson(apiUrl($project, '/me'))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('rejects requests that did not come from the app itself', function (array $headers): void {
    $project = appWithTables();

    $this->withCredentials()->withUnencryptedCookie('pb_preview', previewToken($project))
        ->withHeaders($headers + ['Accept' => 'application/json'])
        ->postJson(tablesUrl($project, '/products'), ['data' => ['name' => 'x']])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'forbidden');
})->with([
    'no client header' => [[]],
    'another site' => [['X-PromoBuilder' => '1', 'Sec-Fetch-Site' => 'same-site']],
]);

it('is called by the template SDK with the client header it requires', function (): void {
    $sdk = (string) file_get_contents(resource_path('project-template/src/lib/promobuilder.ts'));

    expect($sdk)->toContain(sprintf('"%s": "%s"', AuthenticateAppRequest::CLIENT_HEADER, AuthenticateAppRequest::CLIENT_HEADER_VALUE));
});

it('rejects users who lost access to the project', function (): void {
    $project = appWithTables();
    $member = User::factory()->create();
    $project->members()->create(['user_id' => $member->id, 'role' => ProjectRole::Viewer]);
    $request = asApp($project, $member);
    $project->members()->where('user_id', $member->id)->delete();

    $request->getJson(apiUrl($project, '/me'))->assertForbidden();
});

it('creates, reads, updates and deletes rows, filling the platform columns', function (): void {
    $project = appWithTables();

    $created = asApp($project)->postJson(tablesUrl($project, '/tasks'), ['data' => ['title' => 'Comprar', 'done' => false, 'owner_id' => 999]])
        ->assertCreated()
        ->assertJsonPath('title', 'Comprar')
        ->assertJsonPath('done', 0)
        ->assertJsonPath('owner_id', $project->owner_id)
        ->json();

    expect($created['id'])->toBeInt()->and($created['created_at'])->toBeString();
    $url = tablesUrl($project, '/tasks/'.$created['id']);

    asApp($project)->getJson($url)->assertOk()->assertJsonPath('title', 'Comprar');
    asApp($project)->patchJson($url, ['data' => ['done' => true]])->assertOk()->assertJsonPath('done', 1)->assertJsonPath('title', 'Comprar');
    asApp($project)->deleteJson($url)->assertNoContent();
    asApp($project)->getJson($url)->assertNotFound()->assertJsonPath('error.code', 'not_found');
});

it('stores lists and objects as JSON text', function (): void {
    $project = appWithTables();

    asApp($project)->postJson(tablesUrl($project, '/products'), ['data' => ['name' => 'Dipirona', 'tags' => ['dor', 'febre']]])
        ->assertCreated()
        ->assertJsonPath('tags', '["dor","febre"]');
});

it('lists rows with filters, ordering, columns and pagination', function (): void {
    $project = appWithTables();

    foreach ([['A', 900], ['B', 1500], ['C', 3000], ['Dorflex', null]] as [$name, $price]) {
        asApp($project)->postJson(tablesUrl($project, '/products'), ['data' => ['name' => $name, 'price' => $price]])->assertCreated();
    }

    $query = http_build_query([
        'where' => json_encode(['price' => ['gte' => 1000]]),
        'orderBy' => 'price',
        'order' => 'desc',
        'select' => 'name,price',
        'perPage' => 1,
    ]);

    asApp($project)->getJson(tablesUrl($project, '/products?'.$query))
        ->assertOk()
        ->assertExactJson(['data' => [['name' => 'C', 'price' => 3000]], 'page' => 1, 'perPage' => 1, 'hasMore' => true]);

    asApp($project)->getJson(tablesUrl($project, '/products?'.http_build_query(['where' => json_encode(['price' => ['isNull' => true]])])))
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Dorflex');

    asApp($project)->getJson(tablesUrl($project, '/products?'.http_build_query(['where' => json_encode(['name' => ['in' => ['A', 'B']]])])))
        ->assertJsonCount(2, 'data');

    asApp($project)->getJson(tablesUrl($project, '/products?'.http_build_query(['where' => json_encode(['name' => ['contains' => 'orf']])])))
        ->assertJsonCount(1, 'data');
});

it('keeps per-user rows private to their owner', function (): void {
    $project = appWithTables();
    $editor = User::factory()->create();
    $project->members()->create(['user_id' => $editor->id, 'role' => ProjectRole::Editor]);
    $id = asApp($project)->postJson(tablesUrl($project, '/tasks'), ['data' => ['title' => 'Minha']])->json('id');

    asApp($project, $editor)->getJson(tablesUrl($project, '/tasks'))->assertOk()->assertJsonCount(0, 'data');
    asApp($project, $editor)->getJson(tablesUrl($project, "/tasks/{$id}"))->assertNotFound();
    asApp($project, $editor)->patchJson(tablesUrl($project, "/tasks/{$id}"), ['data' => ['title' => 'x']])->assertNotFound();
    asApp($project, $editor)->deleteJson(tablesUrl($project, "/tasks/{$id}"))->assertNotFound();
});

it('lets the app only read read-only tables', function (): void {
    $project = appWithTables();

    asApp($project)->getJson(tablesUrl($project, '/ufs'))->assertOk()->assertJsonPath('data.0.sigla', 'SP');
    asApp($project)->postJson(tablesUrl($project, '/ufs'), ['data' => ['sigla' => 'RJ']])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'read_only');
});

it('serves only tables declared in app.config.json', function (): void {
    $project = appWithTables();

    asApp($project)->getJson(tablesUrl($project, '/secrets'))
        ->assertNotFound()
        ->assertJsonPath('error.code', 'table_not_declared');
});

it('reports rows the database refuses', function (array $data, string $code): void {
    $project = appWithTables();
    asApp($project)->postJson(tablesUrl($project, '/products'), ['data' => ['name' => 'Único']])->assertCreated();

    asApp($project)->postJson(tablesUrl($project, '/products'), ['data' => $data])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', $code);
})->with([
    'unique' => [['name' => 'Único'], 'constraint'],
    'not null' => [['price' => 3], 'constraint'],
    'wrong type' => [['name' => 'x', 'price' => 'caro'], 'constraint'],
]);

it('validates the row payload', function (array $body): void {
    $project = appWithTables();

    asApp($project)->postJson(tablesUrl($project, '/products'), $body)->assertUnprocessable()->assertJsonPath('error.code', 'invalid');
})->with([
    'missing data' => [[]],
    'list instead of object' => [['data' => [1, 2]]],
    'unknown column' => [['data' => ['nome' => 'x']]],
    'too large' => [['data' => ['name' => str_repeat('a', 70_000)]]],
]);

it('validates the list parameters', function (array $query): void {
    $project = appWithTables();

    asApp($project)->getJson(tablesUrl($project, '/products?'.http_build_query($query)))
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid');
})->with([
    'where not json' => [['where' => '{bad']],
    'unknown column in where' => [['where' => json_encode(['nome' => 'x'])]],
    'unknown operator' => [['where' => json_encode(['price' => ['between' => 1]])]],
    'page size too big' => [['perPage' => 500]],
    'unknown order column' => [['orderBy' => 'nome']],
    'unknown select column' => [['select' => 'name,secret']],
]);

it('runs the project queries with the signed-in user', function (): void {
    $project = appWithTables(['minhas' => ['sql' => 'SELECT title FROM tasks WHERE owner_id = :current_user AND done = :done', 'params' => ['done']]]);
    $editor = User::factory()->create();
    $project->members()->create(['user_id' => $editor->id, 'role' => ProjectRole::Editor]);
    asApp($project)->postJson(tablesUrl($project, '/tasks'), ['data' => ['title' => 'Do dono']]);
    asApp($project, $editor)->postJson(tablesUrl($project, '/tasks'), ['data' => ['title' => 'Do editor']]);

    asApp($project, $editor)->postJson(apiUrl($project, '/db/queries/minhas'), ['params' => ['done' => false, 'current_user' => $project->owner_id]])
        ->assertOk()
        ->assertExactJson(['data' => [['title' => 'Do editor']]]);
});

it('caps the size of a query result', function (): void {
    config()->set('promobuilder.app_databases.max_query_bytes', 100);
    $project = appWithTables(['grande' => ['sql' => "SELECT printf('%.500c', 'x') AS texto", 'params' => []]]);

    asApp($project)->postJson(apiUrl($project, '/db/queries/grande'))
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'result_too_large');
});

it('never lets a project query read other users\' private rows', function (string $sql): void {
    $project = appWithTables(['vaza' => ['sql' => $sql, 'params' => []]]);
    $editor = User::factory()->create();
    $project->members()->create(['user_id' => $editor->id, 'role' => ProjectRole::Editor]);
    asApp($project)->postJson(tablesUrl($project, '/tasks'), ['data' => ['title' => 'Segredo do dono']]);
    asApp($project, $editor)->postJson(tablesUrl($project, '/tasks'), ['data' => ['title' => 'Do editor']]);

    $rows = asApp($project, $editor)->postJson(apiUrl($project, '/db/queries/vaza'))->assertOk()->json('data');

    expect(json_encode($rows))->not->toContain('Segredo do dono');
})->with([
    'or true' => ['SELECT title FROM tasks WHERE owner_id = :current_user OR 1'],
    'union' => ['SELECT title FROM tasks UNION ALL SELECT title FROM tasks WHERE owner_id = :current_user'],
    'no filter' => ['SELECT title FROM tasks'],
    'subquery count' => ['SELECT (SELECT group_concat(title) FROM tasks) AS title'],
]);

it('reports a query that no longer matches the schema', function (): void {
    $project = appWithTables(['velha' => ['sql' => 'SELECT sumiu FROM products', 'params' => []]]);

    asApp($project)->postJson(apiUrl($project, '/db/queries/velha'))
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'out_of_date');
});

it('rejects unknown project queries and missing parameters', function (): void {
    $project = appWithTables(['abertas' => ['sql' => 'SELECT title FROM tasks WHERE done = :done', 'params' => ['done']]]);

    asApp($project)->postJson(apiUrl($project, '/db/queries/nada'))->assertNotFound()->assertJsonPath('error.code', 'query_not_found');
    asApp($project)->postJson(apiUrl($project, '/db/queries/abertas'), ['params' => []])->assertUnprocessable();
});

it('grants no cross-origin access to the gateway', function (): void {
    $project = appWithTables();

    $response = $this->call('OPTIONS', tablesUrl($project, '/products'), server: [
        'HTTP_ORIGIN' => 'http://'.str_repeat('b', 26).'.preview.test',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'x-promobuilder,content-type',
    ]);

    expect($response->headers->has('Access-Control-Allow-Origin'))->toBeFalse();
});

it('throttles before checking the session', function (): void {
    config()->set('promobuilder.apps.requests_per_minute', 2);
    $project = appWithTables();

    foreach (range(1, 2) as $attempt) {
        $this->withHeaders(['X-PromoBuilder' => '1'])->getJson(apiUrl($project, '/me'))->assertUnauthorized();
    }

    $this->withHeaders(['X-PromoBuilder' => '1'])->getJson(apiUrl($project, '/me'))->assertTooManyRequests();
});
