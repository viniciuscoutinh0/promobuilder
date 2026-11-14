<?php

declare(strict_types=1);

use App\Actions\Preview\ExchangePreviewCode;
use App\Actions\Preview\IssuePreviewCode;
use App\Actions\Publishing\ExchangeAppCode;
use App\Actions\Publishing\IssueAppCode;
use App\Actions\Publishing\PublishVersion;
use App\Actions\Publishing\ResolvePublishedBuild;
use App\Actions\Publishing\UnpublishApp;
use App\Enums\AppAccess;
use App\Exceptions\Publishing\AppAccessDenied;
use App\Exceptions\Publishing\AppSessionInvalid;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;

function publishedProject(array $attributes = []): Project
{
    $project = Project::factory()->create($attributes);
    Version::factory()->for($project)->create(['number' => 1]);
    $published = Version::factory()->for($project)->create(['number' => 2]);
    Version::factory()->for($project)->create(['number' => 3]);
    app(PublishVersion::class)->handle($published, $project->owner);

    return $project->refresh();
}

function appToken(Project $project, ?User $user = null, string $path = '/'): string
{
    $code = app(IssueAppCode::class)->handle($project, $user ?? $project->owner, $path);

    return app(ExchangeAppCode::class)->handle($project, $code)->token;
}

it('issues a single-use code that becomes an app session and keeps the page to return to', function (): void {
    $project = publishedProject();
    $code = app(IssueAppCode::class)->handle($project, $project->owner, '/pedidos?loja=3');

    $session = app(ExchangeAppCode::class)->handle($project, $code);

    expect($session->token)->toHaveLength(64)
        ->and($session->path)->toBe('/pedidos?loja=3')
        ->and(fn () => app(ExchangeAppCode::class)->handle($project, $code))->toThrow(AppSessionInvalid::class);
});

it('only returns to paths on the app itself', function (string $path): void {
    $project = publishedProject();
    $code = app(IssueAppCode::class)->handle($project, $project->owner, $path);

    expect(app(ExchangeAppCode::class)->handle($project, $code)->path)->toBe('/');
})->with(['//evil.example', '/\\evil.example', 'https://evil.example/', 'pedidos', "/\npedidos"]);

it('rejects a code issued for another app or for the preview', function (): void {
    $project = publishedProject();
    $code = app(IssueAppCode::class)->handle($project, $project->owner, '/');
    $previewCode = app(IssuePreviewCode::class)->handle($project, $project->owner);

    expect(fn () => app(ExchangeAppCode::class)->handle(publishedProject(), $code))->toThrow(AppSessionInvalid::class)
        ->and(fn () => app(ExchangeAppCode::class)->handle($project, $previewCode))->toThrow(AppSessionInvalid::class);
});

it('refuses a code to users who may not open the app', function (): void {
    expect(fn () => app(IssueAppCode::class)->handle(publishedProject(), User::factory()->create(), '/'))
        ->toThrow(AppAccessDenied::class);
});

it('refuses a code while the app is not published', function (): void {
    $project = Project::factory()->create();

    expect(fn () => app(IssueAppCode::class)->handle($project, $project->owner, '/'))
        ->toThrow(AppAccessDenied::class);
});

it('serves the published version, not the newest one', function (): void {
    $project = publishedProject();

    expect(app(ResolvePublishedBuild::class)->handle($project, appToken($project)))->toBe(2);
});

it('rejects a preview session on the published app', function (): void {
    $project = publishedProject();
    $previewToken = app(ExchangePreviewCode::class)->handle($project, app(IssuePreviewCode::class)->handle($project, $project->owner));

    expect(fn () => app(ResolvePublishedBuild::class)->handle($project, $previewToken))->toThrow(AppSessionInvalid::class)
        ->and(fn () => app(ResolvePublishedBuild::class)->handle($project, ''))->toThrow(AppSessionInvalid::class);
});

it('denies the session once the user loses access', function (): void {
    $project = publishedProject(['app_access' => AppAccess::Company]);
    $user = User::factory()->create();
    $token = appToken($project, $user);
    $project->update(['app_access' => AppAccess::Restricted]);

    $this->travel(ResolvePublishedBuild::CHECK_CACHE_SECONDS + 1)->seconds();

    expect(fn () => app(ResolvePublishedBuild::class)->handle($project->refresh(), $token))->toThrow(AppAccessDenied::class);
});

it('stops serving once the app is taken offline', function (): void {
    $project = publishedProject();
    $token = appToken($project);
    app(UnpublishApp::class)->handle($project, $project->owner);

    $this->travel(ResolvePublishedBuild::CHECK_CACHE_SECONDS + 1)->seconds();

    expect(fn () => app(ResolvePublishedBuild::class)->handle($project->refresh(), $token))->toThrow(AppAccessDenied::class);
});
