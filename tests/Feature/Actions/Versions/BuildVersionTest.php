<?php

declare(strict_types=1);

use App\Actions\Versions\BuildVersion;
use App\Enums\BuildStatus;
use App\Models\Version;
use Illuminate\Support\Facades\Http;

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
