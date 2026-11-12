<?php

declare(strict_types=1);

use App\Actions\Versions\BuildVersion;
use App\Enums\BuildStatus;
use App\Enums\VersionSource;
use App\Jobs\GenerateChangeJob;
use App\Models\Version;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    config()->set('services.builder.url', 'http://builder.test');
});

it('marks the version as built when the builder succeeds', function (): void {
    Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => ''])]);
    $version = Version::factory()->pendingBuild()->create();

    app(BuildVersion::class)->handle($version);

    expect($version->refresh()->build_status)->toBe(BuildStatus::Succeeded)
        ->and($version->build_log)->toBeNull()
        ->and($version->built_at)->not->toBeNull();
});

it('keeps the build log when the build fails', function (): void {
    Http::fake(['builder.test/build' => Http::response(['ok' => false, 'log' => 'Cannot find module'])]);
    $version = Version::factory()->pendingBuild()->create();

    app(BuildVersion::class)->handle($version);

    expect($version->refresh()->build_status)->toBe(BuildStatus::Failed)
        ->and($version->build_log)->toBe('Cannot find module');
});

it('does not rebuild a version that already finished', function (): void {
    Http::fake();
    $version = Version::factory()->create();

    app(BuildVersion::class)->handle($version);

    Http::assertNothingSent();
});

it('starts an automatic fix when a build made by the agent fails', function (VersionSource $source, bool $expected): void {
    Queue::fake([GenerateChangeJob::class]);
    Http::fake(['builder.test/build' => Http::response(['ok' => false, 'log' => 'boom'])]);
    $version = Version::factory()->pendingBuild()->create(['source' => $source]);
    $version->update(['created_by' => $version->project->owner_id]);

    app(BuildVersion::class)->handle($version->refresh());

    $expected
        ? Queue::assertPushed(GenerateChangeJob::class)
        : Queue::assertNothingPushed();
})->with([
    'chat' => [VersionSource::Chat, true],
    'autofix' => [VersionSource::Autofix, true],
    'manual' => [VersionSource::Manual, false],
    'restore' => [VersionSource::Restore, false],
]);

it('stores the app manifest of a successful build', function (): void {
    Http::fake(['builder.test/build' => Http::response([
        'ok' => true,
        'log' => '',
        'appConfig' => '{"collections": {"tasks": {"access": "per-user"}}}',
    ])]);
    $version = Version::factory()->pendingBuild()->create();

    app(BuildVersion::class)->handle($version);

    expect($version->refresh()->build_status)->toBe(BuildStatus::Succeeded)
        ->and($version->app_config)->toBe(['collections' => ['tasks' => ['access' => 'per-user']]]);
});

it('fails the build when the app manifest is invalid, so the agent fixes it', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    Http::fake(['builder.test/build' => Http::response([
        'ok' => true,
        'log' => 'built in 2s',
        'appConfig' => '{"collections": {"tasks": {"access": "public"}}}',
    ])]);
    $version = Version::factory()->pendingBuild()->create();
    $version->update(['created_by' => $version->project->owner_id]);

    app(BuildVersion::class)->handle($version->refresh());

    expect($version->refresh()->build_status)->toBe(BuildStatus::Failed)
        ->and($version->build_log)->toContain('app.config.json')->toContain('Collection "tasks" needs "access"')
        ->and($version->app_config)->toBeNull();
    Queue::assertPushed(GenerateChangeJob::class);
});
