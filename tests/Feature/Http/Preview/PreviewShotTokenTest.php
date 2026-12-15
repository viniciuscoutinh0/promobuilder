<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Version;
use App\Services\Auth\ExportTokens;
use App\Services\Decks\DeckContract;
use App\Services\Exports\ExporterClient;

// The exporter photographs the preview for the project's thumbnail (docs/design.md, fatia 11) with a
// token that serves only the build's files: the app shows no data.

function previewShotHost(Project $project, string $path, int $port = ExporterClient::NGINX_EXPORT_PORT): string
{
    return "http://{$project->public_id}.preview.test:{$port}{$path}";
}

it('serves the build of the token version to the exporter', function (): void {
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->create(['number' => 3]);
    Version::factory()->for($project)->create(['number' => 4]);

    $this->withHeaders([DeckContract::exportTokenHeader() => app(ExportTokens::class)->issueForPreview($version)])
        ->get(previewShotHost($project, '/__pb/check'))
        ->assertNoContent()
        ->assertHeader('X-Preview-Version', '3');
});

// Redis gives a bare number back as a string: the array cache of the other tests would hide that.
it('serves the build when the token lives in Redis, as in production', function (): void {
    config()->set('cache.default', 'redis');
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->create(['number' => 7]);

    $this->withHeaders([DeckContract::exportTokenHeader() => app(ExportTokens::class)->issueForPreview($version)])
        ->get(previewShotHost($project, '/__pb/check'))
        ->assertNoContent()
        ->assertHeader('X-Preview-Version', '7');
});

it('refuses a token of another project, an expired one, a forged one and a deck export token', function (): void {
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->create();
    $other = Version::factory()->create();
    $tokens = app(ExportTokens::class);

    foreach ([$tokens->issueForPreview($other), 'forged', $tokens->issue($version, $project->owner)] as $token) {
        $this->withHeaders([DeckContract::exportTokenHeader() => $token])->get(previewShotHost($project, '/__pb/check'))->assertUnauthorized();
    }

    $token = $tokens->issueForPreview($version);
    $this->travel(ExporterClient::SCREENSHOT_TIMEOUT_SECONDS + 1)->seconds();
    $this->withHeaders([DeckContract::exportTokenHeader() => $token])->get(previewShotHost($project, '/__pb/check'))->assertUnauthorized();
});

it('ignores the token outside the export port', function (): void {
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->create();

    $this->withHeaders([DeckContract::exportTokenHeader() => app(ExportTokens::class)->issueForPreview($version)])
        ->get(previewShotHost($project, '/__pb/check', 80))
        ->assertUnauthorized();
});

// The routes a deck export reads drop RefuseExportToken, but on the preview host only the cookie signs in.
it('never lets the token read the app data', function (): void {
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->create();
    $headers = [DeckContract::exportTokenHeader() => app(ExportTokens::class)->issueForPreview($version), 'X-PromoBuilder' => '1', 'Accept' => 'application/json'];

    $this->withHeaders($headers)->getJson(previewShotHost($project, '/_api/me'))->assertUnauthorized();
    $this->withHeaders($headers)->getJson(previewShotHost($project, '/_api/db/tables/pedidos'))->assertUnauthorized();
});

it('never opens the published app with a preview token', function (): void {
    $project = Project::factory()->create(['slug' => 'vendas']);
    $version = Version::factory()->for($project)->create();
    $project->update(['published_version_id' => $version->id]);

    $this->withHeaders([DeckContract::exportTokenHeader() => app(ExportTokens::class)->issueForPreview($version)])
        ->get('http://vendas.apps.test:'.ExporterClient::NGINX_EXPORT_PORT.'/__pb/check')
        ->assertUnauthorized();
});
