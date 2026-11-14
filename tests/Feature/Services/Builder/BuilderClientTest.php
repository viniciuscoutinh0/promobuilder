<?php

declare(strict_types=1);

use App\Data\Visual\VisualTargetData;
use App\Exceptions\Builder\BuildAlreadyRunning;
use App\Exceptions\Builder\BuilderUnavailable;
use App\Exceptions\Visual\VisualEditUnsupported;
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

it('asks the builder to describe an element of a file', function (): void {
    Http::fake(['builder.test/visual/inspect' => Http::response(['ok' => true, 'element' => [
        'tag' => 'h1', 'text' => 'Pedidos', 'classEditable' => true, 'className' => 'text-2xl', 'snippet' => '<h1>Pedidos</h1>',
    ]])]);
    $target = VisualTargetData::fromSrc('src/pages/Index.tsx:7:6');

    $element = app(BuilderClient::class)->inspectElement('source', $target);

    expect($element->tag)->toBe('h1')
        ->and($element->text)->toBe('Pedidos')
        ->and($element->classEditable)->toBeTrue()
        ->and($element->className)->toBe('text-2xl')
        ->and($element->target)->toBe($target);
    Http::assertSent(fn (Request $request): bool => $request['source'] === 'source' && $request['line'] === 7 && $request['column'] === 6);
});

it('asks the builder to change an element and returns the new file', function (): void {
    Http::fake(['builder.test/visual/apply' => Http::response(['ok' => true, 'source' => 'new source'])]);

    $source = app(BuilderClient::class)->applyVisualEdit('old', VisualTargetData::fromSrc('src/App.tsx:3:2'), 'Oi', null);

    expect($source)->toBe('new source');
    Http::assertSent(fn (Request $request): bool => $request['text'] === 'Oi' && ! array_key_exists('className', $request->data()));
});

it('reports edits the builder cannot make', function (): void {
    Http::fake(['builder.test/visual/*' => Http::response(['ok' => false, 'reason' => 'not_found', 'message' => 'No JSX element'])]);

    expect(fn () => app(BuilderClient::class)->inspectElement('x', VisualTargetData::fromSrc('src/App.tsx:3:2')))
        ->toThrow(VisualEditUnsupported::class, 'No JSX element');
});
