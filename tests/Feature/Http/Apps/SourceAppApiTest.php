<?php

declare(strict_types=1);

use App\Actions\Publishing\PublishVersion;
use App\Enums\AppAccess;
use App\Enums\AppEnvironment;
use App\Enums\HostKind;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\Version;
use App\Services\AppData\AppDatabase;
use App\Services\Auth\ExportTokens;
use App\Services\Decks\DeckContract;
use App\Services\Exports\ExporterClient;
use Illuminate\Testing\TestResponse;

// A deck made from an app reads the app's published tables and queries with the reader's own
// access, as if the reader opened the app (ADR 0025).
usesTemporaryAppDatabases();

function sourceApp(): Project
{
    $app = Project::factory()->create(['slug' => 'pedidos-compras']);
    $pedidos = 'CREATE TABLE pedidos (id INTEGER PRIMARY KEY, owner_id INTEGER, status TEXT, valor INTEGER, created_at TEXT, updated_at TEXT) STRICT;';
    $version = Version::factory()->for($app)->create([
        'app_config' => [
            'tables' => ['pedidos' => ['access' => 'per-user']],
            'queries' => ['total_pedidos' => ['sql' => 'SELECT COUNT(*) AS total, SUM(valor) AS valor FROM pedidos', 'params' => []]],
        ],
        'app_migrations' => [['name' => '001_pedidos.sql', 'sql' => $pedidos]],
    ]);
    app(PublishVersion::class)->handle($version, $app->owner);

    return $app->refresh();
}

function addPedido(Project $app, User $owner, string $status, int $valor): void
{
    app(AppDatabase::class)->connect($app, AppEnvironment::Production)
        ->prepare('INSERT INTO pedidos (owner_id, status, valor) VALUES (?, ?, ?)')
        ->execute([$owner->id, $status, $valor]);
}

function deckFrom(Project $app, array $attributes = []): Project
{
    return Project::factory()->deck()->create(['owner_id' => $app->owner_id, 'source_app_id' => $app->id, ...$attributes]);
}

function sourceApi(Project $deck, string $method, string $path, ?User $user = null, array $data = []): TestResponse
{
    return asApp($deck, $user)->json($method, apiUrl($deck, "/source-app{$path}"), $data);
}

it('reads the rows of the app the deck came from, from its published database', function (): void {
    $app = sourceApp();
    addPedido($app, $app->owner, 'aprovado', 100);

    sourceApi(deckFrom($app), 'GET', '/tables/pedidos')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', 'aprovado');
});

it('runs a query of the app', function (): void {
    $app = sourceApp();
    addPedido($app, $app->owner, 'aprovado', 100);
    addPedido($app, $app->owner, 'pendente', 50);

    sourceApi(deckFrom($app), 'POST', '/queries/total_pedidos')
        ->assertOk()
        ->assertExactJson(['data' => [['total' => 2, 'valor' => 150]]]);
});

it('gives each reader only what the app gives that person', function (): void {
    $app = sourceApp();
    $editor = ProjectMember::factory()->for($app)->create()->user;
    addPedido($app, $app->owner, 'aprovado', 100);
    addPedido($app, $editor, 'pendente', 50);
    $deck = deckFrom($app);
    ProjectMember::factory()->for($deck)->create(['user_id' => $editor->id]);

    sourceApi($deck, 'GET', '/tables/pedidos', $editor)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', 'pendente');
    sourceApi($deck, 'POST', '/queries/total_pedidos', $editor)->assertExactJson(['data' => [['total' => 1, 'valor' => 50]]]);
});

it('refuses a reader of the deck who may not open the app', function (): void {
    $app = sourceApp();
    $deck = deckFrom($app);
    $viewer = ProjectMember::factory()->for($deck)->create()->user;

    sourceApi($deck, 'GET', '/tables/pedidos', $viewer)->assertForbidden()->assertJsonPath('error.code', 'source_app_no_access');
    sourceApi($deck, 'POST', '/queries/total_pedidos', $viewer)->assertForbidden()->assertJsonPath('error.code', 'source_app_no_access');
});

it('refuses while the app is not published', function (): void {
    $app = Project::factory()->create();

    sourceApi(deckFrom($app), 'GET', '/tables/pedidos')->assertForbidden()->assertJsonPath('error.code', 'source_app_not_published');
});

it('answers 404 to a deck made from no app', function (): void {
    $deck = Project::factory()->deck()->create();

    sourceApi($deck, 'GET', '/tables/pedidos')->assertNotFound();
});

it('answers 404 once the app is deleted', function (): void {
    $app = sourceApp();
    $deck = deckFrom($app);

    $app->delete();

    sourceApi($deck, 'GET', '/tables/pedidos')->assertNotFound();
});

it('only reads: the app\'s rows cannot be changed through the deck', function (): void {
    $app = sourceApp();

    sourceApi(deckFrom($app), 'POST', '/tables/pedidos', data: ['data' => ['status' => 'novo']])->assertStatus(405);
});

it('lets the exporter read the app as the person of the token', function (): void {
    $app = sourceApp();
    addPedido($app, $app->owner, 'aprovado', 100);
    $deck = deckFrom($app, ['slug' => 'resultado-compras']);
    app(PublishVersion::class)->handle(Version::factory()->for($deck)->create(), $deck->owner);
    $token = app(ExportTokens::class)->issue($deck->refresh()->publishedVersion, $deck->owner);

    $this->withHeaders([DeckContract::exportTokenHeader() => $token, 'X-PromoBuilder' => '1', 'Accept' => 'application/json'])
        ->getJson("http://{$deck->slug}.apps.test:".ExporterClient::NGINX_EXPORT_PORT.'/_api/source-app/tables/pedidos')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('refuses an anonymous visitor of a public deck', function (): void {
    $app = sourceApp();
    $deck = deckFrom($app, ['slug' => 'resultado-publico', 'app_access' => AppAccess::Public]);
    app(PublishVersion::class)->handle(Version::factory()->for($deck)->create(), $deck->owner);

    $this->withHeaders(['X-PromoBuilder' => '1', 'Accept' => 'application/json'])
        ->getJson("http://{$deck->slug}.apps.test/_api/source-app/tables/pedidos")
        ->assertForbidden();
});

it('reads the app on the published deck with the visitor\'s session', function (): void {
    $app = sourceApp();
    addPedido($app, $app->owner, 'aprovado', 100);
    $deck = deckFrom($app, ['slug' => 'resultado-sessao']);
    app(PublishVersion::class)->handle(Version::factory()->for($deck)->create(), $deck->owner);
    $deck->refresh();

    $this->withCredentials()->withUnencryptedCookie('pb_app', hostSession(HostKind::App, $deck))
        ->withHeaders(['X-PromoBuilder' => '1', 'Accept' => 'application/json'])
        ->getJson("http://{$deck->slug}.apps.test/_api/source-app/tables/pedidos")
        ->assertOk()
        ->assertJsonCount(1, 'data');
});
