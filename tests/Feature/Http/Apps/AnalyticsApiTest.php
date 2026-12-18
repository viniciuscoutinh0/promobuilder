<?php

declare(strict_types=1);

use App\Actions\Publishing\PublishVersion;
use App\Enums\AppAccess;
use App\Enums\HostKind;
use App\Models\AppPageView;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use Illuminate\Testing\TestResponse;

usesTemporaryAppDatabases();

function companyApp(): Project
{
    $project = Project::factory()->create(['slug' => 'vendas', 'app_access' => AppAccess::Company]);
    app(PublishVersion::class)->handle(Version::factory()->for($project)->create(['number' => 2]), $project->owner);

    return $project->refresh();
}

function sendView(Project $project, User $user, mixed $path): TestResponse
{
    return test()->withCredentials()->withUnencryptedCookie('pb_app', hostSession(HostKind::App, $project, $user))
        ->withHeaders(['X-PromoBuilder' => '1', 'Accept' => 'application/json'])
        ->postJson("http://{$project->slug}.apps.test/_api/analytics/view", ['path' => $path]);
}

it('counts the page a person opened in the published app', function (): void {
    $project = companyApp();
    $visitor = User::factory()->create();

    sendView($project, $visitor, '/pedidos/42?aba=itens')->assertNoContent();

    expect(AppPageView::query()->sole())
        ->user_id->toBe($visitor->id)
        ->path->toBe('/pedidos/:id');
});

it('refuses a missing path or one that is not text', function (mixed $path): void {
    sendView(companyApp(), User::factory()->create(), $path)->assertUnprocessable();

    expect(AppPageView::query()->count())->toBe(0);
})->with(['missing' => [null], 'number' => [42], 'list' => [['a']]]);

it('lives only on the published app, never on the preview', function (): void {
    $project = companyApp();

    asApp($project, User::factory()->create())->postJson(apiUrl($project, '/analytics/view'), ['path' => '/'])->assertNotFound();
});

it('counts anonymous visitors of a public app by a random cookie that names nobody', function (): void {
    $project = Project::factory()->create(['slug' => 'pesquisa', 'app_access' => AppAccess::Public]);
    app(PublishVersion::class)->handle(Version::factory()->for($project)->create(['number' => 1]), $project->owner);
    $anonymous = fn () => test()->withHeaders(['X-PromoBuilder' => '1', 'Accept' => 'application/json']);

    $cookie = $anonymous()->postJson('http://pesquisa.apps.test/_api/analytics/view', ['path' => '/'])
        ->assertNoContent()
        ->getCookie('pb_visitor', decrypt: false);
    $anonymous()->withCredentials()->withUnencryptedCookie('pb_visitor', $cookie->getValue())
        ->postJson('http://pesquisa.apps.test/_api/analytics/view', ['path' => '/resultado'])
        ->assertNoContent();

    $views = AppPageView::query()->orderBy('id')->get();
    expect($views)->toHaveCount(2)
        ->and($views->pluck('user_id')->all())->toBe([null, null])
        ->and($views->pluck('visitor')->unique())->toHaveCount(1)
        ->and($views[0]->visitor)->not->toBe($cookie->getValue())
        ->and($views->pluck('starts_visit')->all())->toBe([true, false]);
});
