<?php

declare(strict_types=1);

use App\Actions\Apps\ResolveSourceAppContext;
use App\Actions\Publishing\PublishVersion;
use App\Enums\AppEnvironment;
use App\Exceptions\Apps\AppSourceAppRefused;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;

usesTemporaryAppDatabases();

it('gives the app\'s published version and production data, as the reader', function (): void {
    $app = Project::factory()->create();
    $version = Version::factory()->for($app)->create(['app_config' => ['tables' => ['pedidos' => ['access' => 'per-user']], 'queries' => []]]);
    app(PublishVersion::class)->handle($version, $app->owner);
    $deck = Project::factory()->deck()->create(['source_app_id' => $app->id]);

    $context = app(ResolveSourceAppContext::class)->handle($deck, $app->owner);

    expect($context->project->is($app))->toBeTrue()
        ->and($context->environment)->toBe(AppEnvironment::Production)
        ->and($context->versionId)->toBe($version->id)
        ->and($context->user->is($app->owner))->toBeTrue()
        ->and($context->manifest->table('pedidos'))->not->toBeNull();
});

it('gives nothing for a deck made from no app', function (): void {
    expect(app(ResolveSourceAppContext::class)->handle(Project::factory()->deck()->create(), User::factory()->create()))->toBeNull();
});

it('refuses a reader who may not open the app, and an app not published', function (): void {
    $app = Project::factory()->create();
    $deck = Project::factory()->deck()->create(['source_app_id' => $app->id]);

    expect(fn () => app(ResolveSourceAppContext::class)->handle($deck, User::factory()->create()))->toThrow(AppSourceAppRefused::class, 'may not open')
        ->and(fn () => app(ResolveSourceAppContext::class)->handle($deck, $app->owner))->toThrow(AppSourceAppRefused::class, 'not published');
});
