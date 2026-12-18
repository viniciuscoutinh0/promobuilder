<?php

declare(strict_types=1);

use App\Actions\Publishing\PublishVersion;
use App\Enums\AppAccess;
use App\Enums\HostKind;
use App\Enums\SourceAccess;
use App\Models\DataGrant;
use App\Models\Dataset;
use App\Models\DbConnection;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use Tests\TestCase;

// ADR 0024: a published app open to anyone on the network, anonymous until the visitor signs in.
usesTemporaryAppDatabases();

/**
 * A climate survey open to anyone: answers in a per-user table only the app's admins read, a shared
 * wall, and shared notices whose status only admins write.
 */
function publicApp(): Project
{
    $project = Project::factory()->create(['slug' => 'pesquisa', 'app_access' => AppAccess::Public]);
    $sql = <<<'SQL'
        CREATE TABLE respostas (id INTEGER PRIMARY KEY, owner_id INTEGER, updated_by INTEGER, grupo TEXT NOT NULL, nota INTEGER NOT NULL, created_at TEXT, updated_at TEXT) STRICT;
        CREATE TABLE mural (id INTEGER PRIMARY KEY, owner_id INTEGER, texto TEXT NOT NULL, created_at TEXT, updated_at TEXT) STRICT;
        CREATE TABLE avisos (id INTEGER PRIMARY KEY, owner_id INTEGER, updated_by INTEGER, texto TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'novo', created_at TEXT, updated_at TEXT) STRICT;
        SQL;
    $published = Version::factory()->for($project)->create([
        'number' => 1,
        'app_config' => [
            'tables' => [
                'respostas' => ['access' => 'per-user', 'managedBy' => ['admin']],
                'mural' => ['access' => 'shared'],
                'avisos' => ['access' => 'shared', 'managedBy' => ['admin'], 'managerColumns' => ['status']],
            ],
            'queries' => ['respostas_por_grupo' => ['sql' => 'SELECT grupo, count(*) AS total FROM respostas GROUP BY grupo', 'params' => []]],
        ],
        'app_migrations' => [['name' => '001_pesquisa.sql', 'sql' => $sql]],
    ]);
    app(PublishVersion::class)->handle($published, $project->owner);

    return $project->refresh();
}

function anonymous(): TestCase
{
    return test()->withHeaders(['X-PromoBuilder' => '1', 'Accept' => 'application/json']);
}

function signedIn(Project $project, ?User $user = null): TestCase
{
    return test()->withCredentials()->withUnencryptedCookie('pb_app', hostSession(HostKind::App, $project, $user))
        ->withHeaders(['X-PromoBuilder' => '1', 'Accept' => 'application/json']);
}

function publicApi(string $path): string
{
    return "http://pesquisa.apps.test/_api{$path}";
}

it('lets nginx serve a public app to visitors without a session', function (): void {
    $project = publicApp();

    $this->get('http://pesquisa.apps.test/__pb/check')
        ->assertNoContent()
        ->assertHeader('X-App-Version', '1');
    $this->withUnencryptedCookie('pb_app', 'forged')->get('http://pesquisa.apps.test/__pb/check')->assertNoContent();
});

// Redis gives a bare number back as a string: the array cache of the other tests would hide that.
it('serves a public app again from the Redis cache, as in production', function (): void {
    config()->set('cache.default', 'redis');
    publicApp();

    foreach ([1, 2] as $request) {
        $this->get('http://pesquisa.apps.test/__pb/check')->assertNoContent()->assertHeader('X-App-Version', '1');
    }
});

it('keeps the preview of a public app behind the members login', function (): void {
    $project = publicApp();

    $this->get("http://{$project->public_id}.preview.test/__pb/check")->assertUnauthorized();
});

it('tells the app nobody is signed in', function (): void {
    publicApp();

    anonymous()->getJson(publicApi('/me'))->assertOk()->assertContent('null');
});

it('knows who signed in on a public app', function (): void {
    $project = publicApp();

    signedIn($project)->getJson(publicApi('/me'))->assertOk()->assertJsonPath('id', $project->owner_id);
});

it('signs the visitor out: the cookie is cleared and the old session names nobody', function (): void {
    $project = publicApp();
    $token = hostSession(HostKind::App, $project);

    $this->withUnencryptedCookie('pb_app', $token)->withHeader('X-PromoBuilder', '1')->post('http://pesquisa.apps.test/__pb/logout')
        ->assertNoContent()
        ->assertCookieExpired('pb_app');

    anonymous()->withCredentials()->withUnencryptedCookie('pb_app', $token)->getJson(publicApi('/me'))->assertOk()->assertContent('null');
});

it('signs nobody out from a page that is not the app itself, such as a sibling app', function (): void {
    $project = publicApp();
    $token = hostSession(HostKind::App, $project);

    $this->withUnencryptedCookie('pb_app', $token)->post('http://pesquisa.apps.test/__pb/logout')->assertForbidden();
    $this->withUnencryptedCookie('pb_app', $token)->withHeaders(['X-PromoBuilder' => '1', 'Sec-Fetch-Site' => 'same-site'])
        ->post('http://pesquisa.apps.test/__pb/logout')->assertForbidden();

    $this->flushHeaders()->withCredentials()->withUnencryptedCookie('pb_app', $token)->withHeader('X-PromoBuilder', '1')
        ->getJson(publicApi('/me'))->assertOk()->assertJsonPath('id', $project->owner_id);
});

it('takes anonymous answers that nobody but the app admins reads back', function (): void {
    $project = publicApp();

    $id = anonymous()->postJson(publicApi('/db/tables/respostas'), ['data' => ['grupo' => 'Lojas', 'nota' => 4]])
        ->assertCreated()
        ->assertJsonPath('grupo', 'Lojas')
        ->assertJsonPath('owner_id', null)
        ->assertJsonPath('updated_by', null)
        ->json('id');
    anonymous()->postJson(publicApi('/db/tables/respostas'), ['data' => ['grupo' => 'Lojas', 'nota' => 2]])->assertCreated();

    anonymous()->getJson(publicApi('/db/tables/respostas'))->assertOk()->assertJsonCount(0, 'data');
    anonymous()->getJson(publicApi("/db/tables/respostas/{$id}"))->assertNotFound();
    anonymous()->patchJson(publicApi("/db/tables/respostas/{$id}"), ['data' => ['nota' => 5]])->assertNotFound();
    anonymous()->deleteJson(publicApi("/db/tables/respostas/{$id}"))->assertNotFound();
    anonymous()->postJson(publicApi('/db/queries/respostas_por_grupo'))->assertOk()->assertJsonCount(0, 'data');

    signedIn($project)->getJson(publicApi('/db/tables/respostas'))->assertJsonCount(2, 'data');
    signedIn($project)->postJson(publicApi('/db/queries/respostas_por_grupo'))->assertJsonPath('data.0.total', 2);
});

it('lets anonymous visitors read and write a shared table like anyone else', function (): void {
    $project = publicApp();
    $theirs = signedIn($project)->postJson(publicApi('/db/tables/mural'), ['data' => ['texto' => 'Do dono']])->json('id');

    $id = anonymous()->postJson(publicApi('/db/tables/mural'), ['data' => ['texto' => 'Oi']])->assertCreated()->json('id');
    anonymous()->getJson(publicApi('/db/tables/mural'))->assertJsonCount(2, 'data');
    anonymous()->patchJson(publicApi("/db/tables/mural/{$theirs}"), ['data' => ['texto' => 'Editado']])->assertOk();
    anonymous()->deleteJson(publicApi("/db/tables/mural/{$id}"))->assertNoContent();
});

it('keeps the managed columns and deletes of a managed shared table from anonymous visitors', function (): void {
    publicApp();
    $id = anonymous()->postJson(publicApi('/db/tables/avisos'), ['data' => ['texto' => 'Luz queimada']])->assertCreated()->json('id');

    anonymous()->patchJson(publicApi("/db/tables/avisos/{$id}"), ['data' => ['status' => 'feito']])->assertForbidden();
    anonymous()->deleteJson(publicApi("/db/tables/avisos/{$id}"))->assertNotFound();
});

it('refuses roles, emails and deck downloads to anonymous visitors', function (string $method, string $path): void {
    publicApp();

    anonymous()->json($method, publicApi($path))->assertForbidden()->assertJsonPath('error.code', 'sign_in_required');
})->with([
    ['GET', '/roles'],
    ['POST', '/roles/assign'],
    ['POST', '/emails'],
    ['GET', '/exports'],
]);

it('shows anonymous visitors only the company data that needs no approval', function (SourceAccess $access, int $status): void {
    $project = publicApp();
    $dataset = Dataset::factory()->access($access)->for(DbConnection::factory()->sqlite(houseSqlite())->create(), 'connection')->create([
        'name' => 'produtos',
        'source' => 'produtos',
        'columns' => [['name' => 'id', 'type' => 'integer'], ['name' => 'nome', 'type' => 'string']],
    ]);
    DataGrant::factory()->approved()->for($project->owner)->for($dataset, 'grantable')->create();
    $project->dataSources()->create(['grantable_type' => $dataset->getMorphClass(), 'grantable_id' => $dataset->id]);

    anonymous()->getJson(publicApi('/datasets/produtos'))->assertStatus($status);
    signedIn($project)->getJson(publicApi('/datasets/produtos'))->assertOk();
})->with([
    'free' => [SourceAccess::Free, 200],
    'global' => [SourceAccess::Open, 200],
    'approval' => [SourceAccess::Approval, 403],
]);

it('sends a visitor who clicks Entrar to the platform login and back to the same page', function (): void {
    config()->set('app.url', 'http://builder.test');
    publicApp();

    $this->get('http://pesquisa.apps.test/__pb/login?return='.urlencode('/resultado?grupo=Lojas'))
        ->assertRedirect('http://builder.test/open/pesquisa?path=%2Fresultado%3Fgrupo%3DLojas');
});

it('throttles anonymous visitors by address even when they make up a new cookie each time', function (): void {
    config()->set('promobuilder.apps.requests_per_minute', 2);
    publicApp();

    foreach (['a', 'b'] as $cookie) {
        anonymous()->withCredentials()->withUnencryptedCookie('pb_app', $cookie)->getJson(publicApi('/me'))->assertOk();
    }

    anonymous()->withCredentials()->withUnencryptedCookie('pb_app', 'c')->getJson(publicApi('/me'))->assertTooManyRequests();
});
