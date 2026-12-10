<?php

declare(strict_types=1);

use App\Actions\Publishing\PublishVersion;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\Version;
use App\Services\Auth\ExportTokens;
use App\Services\Decks\DeckContract;
use App\Services\Exports\ExporterClient;

// Routes bind the apps domain at boot: phpunit.xml sets PROMOBUILDER_APPS_DOMAIN=apps.test.
usesTemporaryAppDatabases();

function publishedDeck(): Project
{
    $project = Project::factory()->deck()->create(['slug' => 'resultado-semanal']);
    $version = Version::factory()->for($project)->create(['number' => 4, 'app_config' => ['tables' => [], 'queries' => []]]);
    app(PublishVersion::class)->handle($version, $project->owner);

    return $project->refresh();
}

function exportToken(Project $project, ?User $user = null): string
{
    return app(ExportTokens::class)->issue($project->publishedVersion, $user ?? $project->owner);
}

// The exporter reaches the deck on nginx's export port.
function deckHost(Project $project, string $path, int $port = ExporterClient::NGINX_EXPORT_PORT): string
{
    return "http://{$project->slug}.apps.test:{$port}{$path}";
}

it('opens the published deck to the exporter with a token, naming the version of the token', function (): void {
    $project = publishedDeck();

    $this->withHeaders([DeckContract::exportTokenHeader() => exportToken($project)])->get(deckHost($project, '/__pb/check'))
        ->assertNoContent()
        ->assertHeader('X-App-Project', $project->public_id)
        ->assertHeader('X-App-Version', '4');
});

it('refuses a token of another project, an expired one and a forged one', function (): void {
    $project = publishedDeck();
    $other = Project::factory()->deck()->create(['slug' => 'outro-deck']);
    app(PublishVersion::class)->handle(Version::factory()->for($other)->create(), $other->owner);

    $this->withHeaders([DeckContract::exportTokenHeader() => exportToken($other->refresh())])->get(deckHost($project, '/__pb/check'))->assertUnauthorized();
    $this->withHeaders([DeckContract::exportTokenHeader() => 'forged'])->get(deckHost($project, '/__pb/check'))->assertUnauthorized();

    $token = exportToken($project);
    $this->travel(ExportTokens::TTL_SECONDS + 1)->seconds();
    $this->withHeaders([DeckContract::exportTokenHeader() => $token])->get(deckHost($project, '/__pb/check'))->assertUnauthorized();
});

it('refuses a token once another version is published or its person lost access', function (): void {
    $project = publishedDeck();
    $token = exportToken($project);
    $membership = ProjectMember::factory()->for($project)->create();
    $editor = $membership->user;
    $editorToken = exportToken($project, $editor);

    $membership->delete();
    $this->withHeaders([DeckContract::exportTokenHeader() => $editorToken])->get(deckHost($project, '/__pb/check'))->assertForbidden();

    app(PublishVersion::class)->handle(Version::factory()->for($project)->create(['number' => 5]), $project->owner);
    $this->withHeaders([DeckContract::exportTokenHeader() => $token])->get(deckHost($project, '/__pb/check'))->assertForbidden();
});

it('lets the exporter read the data of the deck as its person, and nothing else', function (): void {
    $project = publishedDeck();
    $headers = [DeckContract::exportTokenHeader() => exportToken($project), 'X-PromoBuilder' => '1', 'Accept' => 'application/json'];

    $this->withHeaders($headers)->getJson(deckHost($project, '/_api/me'))
        ->assertOk()
        ->assertJsonPath('email', $project->owner->email);

    $this->withHeaders($headers)->postJson(deckHost($project, '/_api/roles/assign'), ['role' => 'admin', 'email' => 'x@promofarma.com.br'])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'forbidden');
});

it('never takes a token as the session cookie of the app', function (): void {
    $project = publishedDeck();

    $this->withUnencryptedCookie('pb_app', exportToken($project))->get(deckHost($project, '/__pb/check'))->assertUnauthorized();
});

it('ignores a token that reaches the deck through another port', function (): void {
    $project = publishedDeck();

    $this->withHeaders([DeckContract::exportTokenHeader() => exportToken($project)])->get(deckHost($project, '/__pb/check', 80))
        ->assertUnauthorized();
});
