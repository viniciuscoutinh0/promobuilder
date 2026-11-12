<?php

declare(strict_types=1);

use App\Exceptions\Builder\BuildAlreadyRunning;
use App\Exceptions\Builder\BuilderUnavailable;
use App\Models\Version;
use App\Services\Builder\BuilderClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config()->set('services.builder.url', 'http://builder.test');
});

it('sends the commit to the builder and maps the result', function (): void {
    Http::fake(['builder.test/build' => Http::response(['ok' => false, 'log' => 'Syntax error'])]);
    $version = Version::factory()->pendingBuild()->create(['number' => 3]);

    $result = app(BuilderClient::class)->build($version, 'abc');

    expect($result->succeeded)->toBeFalse()->and($result->log)->toBe('Syntax error');
    Http::assertSent(fn (Request $request): bool => $request['project'] === 'abc'
        && $request['sha'] === $version->commit_sha
        && $request['version'] === 3);
});

it('reports a build already running for the project', function (): void {
    Http::fake(['builder.test/build' => Http::response(['ok' => false], 409)]);

    expect(fn () => app(BuilderClient::class)->build(Version::factory()->create(), 'abc'))
        ->toThrow(BuildAlreadyRunning::class);
});

it('reports the builder as unavailable on server errors and timeouts', function (): void {
    Http::fake(['builder.test/build' => Http::response(null, 500)]);
    expect(fn () => app(BuilderClient::class)->build(Version::factory()->create(), 'abc'))
        ->toThrow(BuilderUnavailable::class);

    Http::fake(['builder.test/build' => Http::failedConnection()]);
    expect(fn () => app(BuilderClient::class)->build(Version::factory()->create(), 'abc'))
        ->toThrow(BuilderUnavailable::class);
});

it('returns the app manifest found in the commit', function (): void {
    Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => '', 'appConfig' => '{"collections": {}}'])]);

    $result = app(BuilderClient::class)->build(Version::factory()->create(), 'abc');

    expect($result->appConfig)->toBe('{"collections": {}}');
});

it('returns no app manifest when the commit has none', function (): void {
    Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => ''])]);

    expect(app(BuilderClient::class)->build(Version::factory()->create(), 'abc')->appConfig)->toBeNull();
});
