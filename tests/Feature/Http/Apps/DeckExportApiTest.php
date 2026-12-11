<?php

declare(strict_types=1);

use App\Actions\Auth\ResolveExportGrant;
use App\Actions\Publishing\PublishVersion;
use App\Enums\HostKind;
use App\Exceptions\Exports\ExportFailed;
use App\Jobs\ExportDeckJob;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\Version;
use App\Services\Auth\ExportTokens;
use App\Services\Decks\DeckContract;
use App\Services\Exports\DeckExports;
use App\Services\Exports\ExporterClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

usesTemporaryAppDatabases();

beforeEach(function (): void {
    config()->set('services.exporter.url', 'http://exporter.test');
    config()->set('services.exporter.token', str_repeat('e', 64));
    Storage::fake('local');
});

function liveDeck(array $attributes = []): Project
{
    $project = Project::factory()->deck()->create(['slug' => 'resultado', 'name' => 'Resultado semanal', ...$attributes]);
    app(PublishVersion::class)->handle(Version::factory()->for($project)->create(['number' => 3]), $project->owner);

    return $project->refresh();
}

function exportsApi(Project $project, string $method, string $path = '', array $data = [], ?User $user = null): TestResponse
{
    return test()->withCredentials()->withUnencryptedCookie('pb_app', hostSession(HostKind::App, $project, $user))
        ->withHeaders(['X-PromoBuilder' => '1', 'Accept' => 'application/json'])
        ->json($method, "http://{$project->slug}.apps.test/_api/exports{$path}", $data);
}

function exporterAnswers(mixed ...$responses): void
{
    $sequence = Http::sequence();
    foreach ($responses as $response) {
        $sequence->push(...$response);
    }
    Http::fake(['exporter.test/export' => $sequence]);
}

it('offers .pptx and PDF on a published deck, and nothing on an app', function (): void {
    exportsApi(liveDeck(), 'GET')->assertOk()->assertExactJson(['formats' => ['pptx', 'pdf']]);

    $app = Project::factory()->create(['slug' => 'painel']);
    app(PublishVersion::class)->handle(Version::factory()->for($app)->create(), $app->owner);
    exportsApi($app->refresh(), 'GET')->assertNotFound();
});

it('exports the published version as the person who asks, through a token only the exporter gets', function (): void {
    $project = liveDeck();
    $sent = null;
    Http::fake(['exporter.test/export' => function (Request $request) use (&$sent) {
        $sent = $request->data();

        return Http::response('PPTX-BYTES', 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation']);
    }]);

    $id = exportsApi($project, 'POST', '', ['format' => 'pptx'])->assertAccepted()->json('id');

    exportsApi($project, 'GET', "/{$id}")->assertOk()->assertJson(['id' => $id, 'status' => 'done']);
    $file = exportsApi($project, 'GET', "/{$id}/file")->assertOk();
    expect($file->streamedContent())->toBe('PPTX-BYTES')
        ->and($file->headers->get('Content-Disposition'))->toContain('Resultado semanal.pptx')
        ->and($sent['url'])->toBe('http://resultado.apps.test:'.ExporterClient::NGINX_EXPORT_PORT.'/?'.DeckContract::exportQuery())
        ->and($sent['format'])->toBe('pptx')
        // The exporter stops first, so its own answer arrives before the connection is cut.
        ->and($sent['timeoutMs'])->toBeLessThan(ExporterClient::TIMEOUT_SECONDS * 1000);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer '.str_repeat('e', 64)));

    $grant = app(ResolveExportGrant::class)->handle($project, $sent['token']);
    expect($grant->user->is($project->owner))->toBeTrue()
        ->and($grant->version->is($project->publishedVersion))->toBeTrue();
});

it('gives the same file for five minutes, then exports again with fresh data', function (): void {
    $project = liveDeck();
    exporterAnswers(['PRIMEIRO', 200], ['SEGUNDO', 200]);

    $first = exportsApi($project, 'POST', '', ['format' => 'pdf'])->json('id');
    $this->travel(4)->minutes();
    expect(exportsApi($project, 'POST', '', ['format' => 'pdf'])->json('id'))->toBe($first);

    $this->travel(2)->minutes();
    $second = exportsApi($project, 'POST', '', ['format' => 'pdf'])->json('id');

    expect($second)->not->toBe($first)
        ->and(exportsApi($project, 'GET', "/{$second}/file")->streamedContent())->toBe('SEGUNDO');
    Http::assertSentCount(2);
});

it('keeps each person\'s export to that person', function (): void {
    $project = liveDeck();
    exporterAnswers(['PPTX', 200]);
    $editor = ProjectMember::factory()->for($project)->create()->user;

    $id = exportsApi($project, 'POST', '', ['format' => 'pptx'])->json('id');

    exportsApi($project, 'GET', "/{$id}", user: $editor)->assertNotFound();
    exportsApi($project, 'GET', "/{$id}/file", user: $editor)->assertNotFound();
});

it('tells the person why the exporter failed, from the code it answers', function (string $answer, int $status, ExportFailed $failure): void {
    $project = liveDeck();
    exporterAnswers([$answer, $status]);

    $id = exportsApi($project, 'POST', '', ['format' => 'pptx'])->json('id');

    exportsApi($project, 'GET', "/{$id}")->assertJson(['status' => 'failed', 'message' => $failure->getMessage()]);
    exportsApi($project, 'GET', "/{$id}/file")->assertNotFound();
})->with([
    'past its time limit' => ['{"error":"timeout"}', 504, ExportFailed::tookTooLong()],
    'the deck did not open' => ['{"error":"deck_unavailable"}', 502, ExportFailed::deckDidNotOpen()],
    'a deck it cannot draw' => ['{"error":"unsupported_deck"}', 422, ExportFailed::unsupportedDeck()],
    'a crash' => ['{"error":"failed"}', 500, ExportFailed::unexpected()],
    'no code at all' => ['Bad Gateway', 502, ExportFailed::unexpected()],
]);

it('tells the person the exporter is down when it does not answer', function (): void {
    $project = liveDeck();
    Http::fake(['exporter.test/export' => fn () => throw new ConnectionException('cURL error 7: Failed to connect')]);

    $id = exportsApi($project, 'POST', '', ['format' => 'pdf'])->json('id');

    exportsApi($project, 'GET', "/{$id}")->assertJson(['status' => 'failed', 'message' => ExportFailed::unavailable()->getMessage()]);
});

it('lets one person have two exports on the way at a time, so others are not kept waiting', function (): void {
    Queue::fake();
    $first = liveDeck();
    $second = liveDeck(['slug' => 'outro', 'owner_id' => $first->owner_id]);

    exportsApi($first, 'POST', data: ['format' => 'pptx'])->assertAccepted();
    exportsApi($first, 'POST', data: ['format' => 'pdf'])->assertAccepted();
    exportsApi($second, 'POST', data: ['format' => 'pptx'], user: $first->owner)->assertStatus(409)->assertJsonPath('error.code', 'busy');
    // Asking again for one on its way is still answered with it.
    exportsApi($first, 'POST', data: ['format' => 'pptx'])->assertAccepted();
});

it('runs each export as a job on the exports queue', function (): void {
    Queue::fake();
    $project = liveDeck();

    $id = exportsApi($project, 'POST', '', ['format' => 'pptx'])->assertAccepted()->assertJson(['status' => 'queued'])->json('id');

    Queue::assertPushedOn(ExportDeckJob::QUEUE, ExportDeckJob::class, fn (ExportDeckJob $job): bool => $job->exportId === $id);
});

it('refuses an unknown format, people without access to the deck, and the exporter\'s own token', function (): void {
    $project = liveDeck();
    $membership = ProjectMember::factory()->for($project)->create();
    $session = hostSession(HostKind::App, $project, $membership->user);
    $membership->delete();

    exportsApi($project, 'POST', '', ['format' => 'docx'])->assertUnprocessable();
    $this->withCredentials()->withUnencryptedCookie('pb_app', $session)->withHeaders(['X-PromoBuilder' => '1', 'Accept' => 'application/json'])
        ->getJson('http://resultado.apps.test/_api/exports')
        ->assertForbidden();

    $token = app(ExportTokens::class)->issue($project->publishedVersion, $project->owner);
    $this->withHeaders([DeckContract::exportTokenHeader() => $token, 'X-PromoBuilder' => '1', 'Accept' => 'application/json'])
        ->postJson('http://resultado.apps.test/_api/exports', ['format' => 'pdf'])
        ->assertForbidden();
});

it('tells the deck an export the queue lost has failed, so it stops waiting, and asks again', function (): void {
    Queue::fake();
    $project = liveDeck();

    $id = exportsApi($project, 'POST', '', ['format' => 'pdf'])->json('id');
    $this->travel(DeckExports::staleSeconds() + 1)->seconds();

    exportsApi($project, 'GET', "/{$id}")->assertJson(['status' => 'failed', 'message' => ExportFailed::lost()->getMessage()]);
    expect(exportsApi($project, 'POST', '', ['format' => 'pdf'])->json('id'))->not->toBe($id);
});

it('does not export once the deck stopped waiting for it', function (): void {
    Queue::fake();
    Http::fake();
    $project = liveDeck();

    $id = exportsApi($project, 'POST', '', ['format' => 'pdf'])->json('id');
    $this->travel(DeckExports::staleSeconds() + 1)->seconds();
    exportsApi($project, 'GET', "/{$id}");

    app()->call([new ExportDeckJob($id), 'handle']);

    Http::assertNothingSent();
    exportsApi($project, 'GET', "/{$id}")->assertJson(['status' => 'failed']);
});

it('names the downloaded file after the deck without characters a file name cannot hold', function (): void {
    $project = liveDeck(['name' => 'Vendas "Sul"/Norte\\2026']);
    exporterAnswers(['PDF', 200]);

    $id = exportsApi($project, 'POST', '', ['format' => 'pdf'])->json('id');

    expect(exportsApi($project, 'GET', "/{$id}/file")->assertOk()->headers->get('Content-Disposition'))->toContain('Vendas Sul Norte 2026.pdf');
});

it('reports a failure of its own and tells the person the export failed', function (): void {
    Exceptions::fake();
    $project = liveDeck();
    Http::fake(['exporter.test/export' => fn () => throw new RuntimeException('unexpected')]);

    $id = exportsApi($project, 'POST', '', ['format' => 'pptx'])->json('id');

    exportsApi($project, 'GET', "/{$id}")->assertJson(['status' => 'failed', 'message' => ExportFailed::unexpected()->getMessage()]);
    Exceptions::assertReported(RuntimeException::class);
});
