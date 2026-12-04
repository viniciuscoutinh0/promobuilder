<?php

declare(strict_types=1);

use App\Data\Visual\VisualTargetData;
use App\Enums\BuildFailure;
use App\Enums\VisualRefusal;
use App\Exceptions\Builder\BuildAlreadyRunning;
use App\Exceptions\Builder\BuilderUnavailable;
use App\Exceptions\Builder\ChecksBusy;
use App\Exceptions\Visual\VisualEditUnsupported;
use App\Models\Project;
use App\Models\Version;
use App\Services\Builder\BuilderClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config()->set('services.builder.url', 'http://builder.test');
});

/**
 * @return array{0: Project, 1: Version}
 */
function buildArgs(): array
{
    $version = Version::factory()->create();

    return [$version->project, $version];
}

it('sends the commit to the builder and maps the result', function (): void {
    Http::fake(['builder.test/build' => Http::response(['ok' => false, 'failure' => 'code', 'log' => 'Syntax error'])]);
    $version = Version::factory()->pendingBuild()->create(['number' => 3]);
    config()->set('promobuilder.app_databases.max_files', 7);

    $result = app(BuilderClient::class)->build($version->project, $version);

    expect($result->succeeded)->toBeFalse()
        ->and($result->failure)->toBe(BuildFailure::Code)
        ->and($result->log)->toBe('Syntax error');
    Http::assertSent(fn (Request $request): bool => $request['project'] === $version->project->public_id
        && $request['sha'] === $version->commit_sha
        && $request['version'] === 3
        && $request['dbLimits']['maxFiles'] === 7);
});

it('never hands a failure of an unknown kind to the agent', function (): void {
    Http::fake(['builder.test/build' => Http::response(['ok' => false, 'log' => 'odd'])]);

    expect(app(BuilderClient::class)->build(...buildArgs())->failure)->toBe(BuildFailure::Internal);
});

it('reports a build already running for the project', function (): void {
    Http::fake(['builder.test/build' => Http::response(['ok' => false], 409)]);

    expect(fn () => app(BuilderClient::class)->build(...buildArgs()))
        ->toThrow(BuildAlreadyRunning::class);
});

it('reports the builder as unavailable on server errors and timeouts', function (): void {
    Http::fake(['builder.test/build' => Http::response(null, 500)]);
    expect(fn () => app(BuilderClient::class)->build(...buildArgs()))
        ->toThrow(BuilderUnavailable::class);

    Http::fake(['builder.test/build' => Http::failedConnection()]);
    expect(fn () => app(BuilderClient::class)->build(...buildArgs()))
        ->toThrow(BuilderUnavailable::class);
});

it('returns the app manifest found in the commit', function (): void {
    Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => '', 'appConfig' => '{"collections": {}}'])]);

    $result = app(BuilderClient::class)->build(...buildArgs());

    expect($result->appConfig)->toBe('{"collections": {}}');
});

it('returns no app manifest when the commit has none', function (): void {
    Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => ''])]);

    expect(app(BuilderClient::class)->build(...buildArgs())->appConfig)->toBeNull();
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
        ->toThrow(fn (VisualEditUnsupported $exception) => expect($exception->reason)->toBe(VisualRefusal::NotFound));
});

it('treats a refusal without a known reason, or a builder error, as the builder being unavailable', function (array $body, int $status): void {
    Http::fake(['builder.test/visual/*' => Http::response($body, $status)]);

    expect(fn () => app(BuilderClient::class)->inspectElement('x', VisualTargetData::fromSrc('src/App.tsx:3:2')))
        ->toThrow(BuilderUnavailable::class);
})->with([
    'unknown reason' => [['ok' => false, 'reason' => 'failed', 'message' => 'x'], 200],
    'builder bug' => [['ok' => false, 'error' => 'boom'], 500],
]);

it('sends the token the builder requires on every call', function (): void {
    config()->set('services.builder.token', 'secret-token');
    Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => ''])]);

    app(BuilderClient::class)->build(...buildArgs());

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer secret-token'));
});

it('checks a commit and maps each step', function (): void {
    Http::fake(['builder.test/check' => Http::response(['ok' => false, 'steps' => [
        ['name' => 'typecheck', 'ok' => true, 'output' => ''],
        ['name' => 'tests', 'ok' => false, 'output' => 'FAIL src/a.test.ts'],
    ]])]);

    $result = app(BuilderClient::class)->check('abc', str_repeat('a', 40));

    expect($result->passed)->toBeFalse()
        ->and($result->steps)->toHaveCount(2)
        ->and($result->steps[1]->name)->toBe('tests')
        ->and($result->steps[1]->passed)->toBeFalse()
        ->and($result->steps[1]->output)->toBe('FAIL src/a.test.ts');
    Http::assertSent(fn (Request $request): bool => $request['project'] === 'abc' && $request['sha'] === str_repeat('a', 40));
});

it('tells when the checker is busy with another project', function (): void {
    Http::fake(['builder.test/check' => Http::response(['ok' => false, 'busy' => true, 'steps' => []], 429)]);

    expect(fn () => app(BuilderClient::class)->check('abc', str_repeat('a', 40)))->toThrow(ChecksBusy::class);
});

it('reports the checker as unavailable when the check cannot run', function (): void {
    Http::fake(['builder.test/check' => Http::response(['ok' => false, 'error' => 'down'], 502)]);

    expect(fn () => app(BuilderClient::class)->check('abc', str_repeat('a', 40)))->toThrow(BuilderUnavailable::class, 'HTTP 502: down');
});
