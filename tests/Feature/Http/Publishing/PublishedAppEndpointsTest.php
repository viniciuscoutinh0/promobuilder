<?php

declare(strict_types=1);

use App\Actions\Auth\IssueHostCode;
use App\Actions\Publishing\PublishVersion;
use App\Enums\AppEnvironment;
use App\Enums\HostKind;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use App\Services\AppData\AppDatabase;

// Routes bind the apps domain at boot: phpunit.xml sets PROMOBUILDER_APPS_DOMAIN=apps.test.
usesTemporaryAppDatabases();

function liveApp(): Project
{
    $project = Project::factory()->create(['slug' => 'painel-vendas']);
    $products = 'CREATE TABLE products (id INTEGER PRIMARY KEY, owner_id INTEGER, name TEXT, created_at TEXT, updated_at TEXT) STRICT;';
    $published = Version::factory()->for($project)->create([
        'number' => 2,
        'app_config' => ['tables' => ['products' => ['access' => 'shared']], 'queries' => []],
        'app_migrations' => [['name' => '001_products.sql', 'sql' => $products]],
    ]);
    Version::factory()->for($project)->create(['number' => 3, 'app_config' => ['tables' => ['drafts' => ['access' => 'shared']], 'queries' => []]]);
    app(PublishVersion::class)->handle($published, $project->owner);

    return $project->refresh();
}

function appHost(Project $project, string $path): string
{
    return "http://{$project->slug}.apps.test{$path}";
}

it('sends a signed in user from the platform to the app with a one-time code', function (): void {
    $project = liveApp();

    $location = $this->actingAs($project->owner)
        ->get(route('apps.open', ['project' => $project->slug, 'path' => '/pedidos']))
        ->assertRedirect()
        ->headers->get('Location');

    expect($location)->toStartWith('http://painel-vendas.apps.test/__pb/auth?code=');
});

it('asks guests to sign in before opening the app', function (): void {
    $project = liveApp();

    $this->get(route('apps.open', ['project' => $project->slug]))->assertRedirect(route('login'));
});

it('explains when the app is not published or the user has no access', function (): void {
    $draft = Project::factory()->create();

    $this->actingAs($draft->owner)->get(route('apps.open', ['project' => $draft->slug]))
        ->assertNotFound()
        ->assertSee('ainda não foi publicado');

    $this->actingAs(User::factory()->create())->get(route('apps.open', ['project' => liveApp()->slug]))
        ->assertForbidden()
        ->assertSee('não tem acesso');
});

it('turns the code into an app cookie and returns to the page the user asked for', function (): void {
    $project = liveApp();
    $code = app(IssueHostCode::class)->handle(HostKind::App, $project, $project->owner, '/pedidos?loja=3');

    $this->get(appHost($project, '/__pb/auth?code='.$code))
        ->assertRedirect('/pedidos?loja=3')
        ->assertCookie('pb_app', encrypted: false);
});

it('rejects a bad code', function (): void {
    $this->get(appHost(liveApp(), '/__pb/auth?code=nope'))->assertForbidden();
});

it('answers the nginx check with the published build', function (): void {
    $project = liveApp();

    $this->withUnencryptedCookie('pb_app', hostSession(HostKind::App, $project))
        ->get(appHost($project, '/__pb/check'))
        ->assertNoContent()
        ->assertHeader('X-App-Project', $project->public_id)
        ->assertHeader('X-App-Version', '2');
});

it('asks nginx to send users without a session to the platform', function (): void {
    $project = liveApp();

    $this->get(appHost($project, '/__pb/check'))->assertUnauthorized();
    $this->withUnencryptedCookie('pb_app', 'forged')->get(appHost($project, '/__pb/check'))->assertUnauthorized();
});

it('denies the nginx check for unknown or unpublished apps', function (): void {
    $this->get('http://nada.apps.test/__pb/check')->assertForbidden();
});

it('redirects to the platform sign-in keeping the page the user opened', function (): void {
    config()->set('app.url', 'http://builder.test');
    $project = liveApp();

    $this->withHeader('X-PB-Return', '/pedidos?loja=3')
        ->get(appHost($project, '/__pb/login'))
        ->assertRedirect('http://builder.test/open/painel-vendas?path=%2Fpedidos%3Floja%3D3');
});

it('does not start a platform session on the app host', function (): void {
    $response = $this->get(appHost(liveApp(), '/__pb/check'));

    $names = array_map(fn ($cookie): string => $cookie->getName(), $response->headers->getCookies());

    expect($names)->not->toContain(config('session.cookie'))->not->toContain('XSRF-TOKEN');
});

it('serves the gateway with production data and the published manifest', function (): void {
    $project = liveApp();
    $request = fn () => $this->withCredentials()->withUnencryptedCookie('pb_app', hostSession(HostKind::App, $project))
        ->withHeaders(['X-PromoBuilder' => '1', 'Accept' => 'application/json']);

    $request()->postJson(appHost($project, '/_api/db/tables/products'), ['data' => ['name' => 'x']])->assertCreated();
    $request()->getJson(appHost($project, '/_api/db/tables/drafts'))->assertNotFound();
    $request()->getJson(appHost($project, '/_api/me'))->assertOk()->assertJsonPath('id', $project->owner_id);

    $db = app(AppDatabase::class)->connect($project, AppEnvironment::Production);
    expect($db->query('SELECT name FROM products')->fetchAll(PDO::FETCH_COLUMN))->toBe(['x'])
        ->and(app(AppDatabase::class)->exists($project, AppEnvironment::Preview))->toBeFalse();
});

it('rejects the gateway without an app session or from a user without access', function (): void {
    $project = liveApp();
    $outsider = User::factory()->create();
    $project->appUsers()->attach($outsider);
    $token = hostSession(HostKind::App, $project, $outsider);
    $project->appUsers()->detach($outsider);

    $this->withHeaders(['X-PromoBuilder' => '1'])->getJson(appHost($project, '/_api/me'))->assertUnauthorized();
    $this->withCredentials()->withUnencryptedCookie('pb_app', $token)
        ->withHeaders(['X-PromoBuilder' => '1'])
        ->getJson(appHost($project, '/_api/me'))
        ->assertForbidden();
});

it('treats array query values as missing instead of failing', function (): void {
    $project = liveApp();

    $this->get(appHost($project, '/__pb/auth?code[]=x'))->assertForbidden();
    $this->actingAs($project->owner)->get(route('apps.open', ['project' => $project->slug]).'?path[]=x')
        ->assertRedirect();
});

it('closes the gateway once the app is unpublished', function (): void {
    $project = liveApp();
    $token = hostSession(HostKind::App, $project);
    $project->update(['published_version_id' => null]);

    $this->withCredentials()->withUnencryptedCookie('pb_app', $token)
        ->withHeaders(['X-PromoBuilder' => '1', 'Accept' => 'application/json'])
        ->getJson(appHost($project, '/_api/me'))
        ->assertForbidden();
});

it('clears the https cookie with the same attributes, or the browser would keep it', function (): void {
    config()->set('app.url', 'https://builder.example.com');
    $project = liveApp();

    $cookie = $this->post(appHost($project, '/__pb/logout'))->assertNoContent()->getCookie('__Host-pb_app', decrypt: false);

    expect($cookie->isSecure())->toBeTrue()
        ->and($cookie->getPath())->toBe('/')
        ->and($cookie->isCleared())->toBeTrue();
});

it('signs the preview out too: its files then ask for the session again', function (): void {
    $project = Project::factory()->create();
    Version::factory()->for($project)->create();
    $token = previewToken($project);

    $this->withUnencryptedCookie('pb_preview', $token)->post("http://{$project->public_id}.preview.test/__pb/logout")->assertNoContent();

    $this->withUnencryptedCookie('pb_preview', $token)->get("http://{$project->public_id}.preview.test/__pb/check")->assertUnauthorized();
});

it('uses a host-only cookie name on https so sibling apps cannot plant a session', function (): void {
    config()->set('app.url', 'https://builder.example.com');
    $project = liveApp();
    $code = app(IssueHostCode::class)->handle(HostKind::App, $project, $project->owner, '/');

    $cookie = $this->get(appHost($project, '/__pb/auth?code='.$code))->getCookie('__Host-pb_app', decrypt: false);

    expect($cookie->isSecure())->toBeTrue()
        ->and($cookie->getDomain())->toBeNull()
        ->and($cookie->getPath())->toBe('/');
});
