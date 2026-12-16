<?php

declare(strict_types=1);

use App\Enums\ProjectKind;
use App\Models\Project;
use App\Models\Version;

// Routes bind the apps domain at boot: phpunit.xml sets PROMOBUILDER_APPS_DOMAIN=apps.test.

function installableApp(array $attributes = []): Project
{
    $project = Project::factory()->create(['slug' => 'painel-vendas', ...$attributes]);
    $project->update(['published_version_id' => Version::factory()->for($project)->create()->id]);

    return $project;
}

it('describes a published app for installing, with no session', function (): void {
    installableApp(['name' => 'Painel']);

    $this->get('http://painel-vendas.apps.test/__pb/manifest.webmanifest')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json')
        ->assertExactJson([
            'name' => 'Painel',
            'short_name' => 'Painel',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => '#ffffff',
            'icons' => [
                ['src' => '/__pb/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/__pb/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
            ],
        ]);
});

it('shortens a long name to its first word under the icon', function (string $name, string $short): void {
    installableApp(['name' => $name]);

    expect($this->get('http://painel-vendas.apps.test/__pb/manifest.webmanifest')->json('short_name'))->toBe($short);
})->with([
    'up to 12 characters' => ['Painel Lojas', 'Painel Lojas'],
    'longer' => ['Painel de vendas por loja', 'Painel'],
    'one long word' => ['Reabastecimento', 'Reabastecime'],
]);

it('serves an empty service worker allowed to control the whole app', function (): void {
    installableApp();

    $response = $this->get('http://painel-vendas.apps.test/__pb/sw.js')
        ->assertOk()
        ->assertHeader('Service-Worker-Allowed', '/');

    expect($response->headers->get('Content-Type'))->toStartWith('text/javascript')
        ->and($response->getContent())->not->toContain('fetch');
});

it('serves the Promofarma icon in both sizes', function (int $size): void {
    installableApp();

    $response = $this->get("http://painel-vendas.apps.test/__pb/icon-{$size}.png")->assertOk()->assertHeader('Content-Type', 'image/png');

    expect(getimagesize($response->baseResponse->getFile()->getPathname())[0])->toBe($size);
})->with([192, 512]);

it('offers no install for a draft, a presentation or an unknown app', function (string $path, ?Closure $make): void {
    $make?->__invoke();

    $this->get("http://painel-vendas.apps.test{$path}")->assertNotFound();
})->with([
    'manifest of a draft' => ['/__pb/manifest.webmanifest', fn () => Project::factory()->create(['slug' => 'painel-vendas'])],
    'manifest of a deck' => ['/__pb/manifest.webmanifest', fn () => installableApp(['kind' => ProjectKind::Deck])],
    'worker of a deck' => ['/__pb/sw.js', fn () => installableApp(['kind' => ProjectKind::Deck])],
    'icon of an unknown app' => ['/__pb/icon-512.png', null],
]);
