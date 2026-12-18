<?php

declare(strict_types=1);

use App\Enums\HostKind;
use App\Http\Controllers\Preview\PreviewController;
use App\Http\Controllers\Publishing\PublishedAppController;
use App\Services\Builder\BuilderContract;

// nginx serves the preview and published hosts from what Laravel and the builder decide: which
// subdomains are hosts, which headers of /__pb/check name the build folder, and where the builder
// writes that folder. Its config file repeats them, so this reads it against the PHP side.

function nginxConfig(): string
{
    return (string) file_get_contents(base_path('.docker/nginx/default.conf'));
}

/**
 * The nginx variable holding a header of the upstream response.
 */
function upstreamHeaderVariable(string $header): string
{
    return '$upstream_http_'.strtolower(str_replace('-', '_', $header));
}

it('accepts the same subdomains as the host routes', function (HostKind $host, string $variable): void {
    expect(nginxConfig())->toContain("(?<{$variable}>{$host->subdomainPattern()})\\.");
})->with([
    [HostKind::Preview, 'project'],
    [HostKind::App, 'app_slug'],
]);

it('serves the preview from the folder the builder writes and the check names', function (): void {
    $root = strtr(BuilderContract::buildDir('preview'), ['{project}' => '$project', '{version}' => '$preview_version']);

    expect(nginxConfig())->toContain("/builds/{$root};")
        ->toContain('auth_request_set $preview_version '.upstreamHeaderVariable(PreviewController::VERSION_HEADER).';');
});

it('serves the published app from the folder the builder writes and the check names', function (): void {
    $root = strtr(BuilderContract::buildDir('live'), ['{project}' => '$app_project', '{version}' => '$app_version']);

    expect(nginxConfig())->toContain("/builds/{$root};")
        ->toContain('auth_request_set $app_project '.upstreamHeaderVariable(PublishedAppController::PROJECT_HEADER).';')
        ->toContain('auth_request_set $app_version '.upstreamHeaderVariable(PublishedAppController::VERSION_HEADER).';');
});

it('names the page to return to in the header the login reads', function (): void {
    $param = 'HTTP_'.strtoupper(str_replace('-', '_', PublishedAppController::RETURN_HEADER));

    expect(nginxConfig())->toContain("fastcgi_param {$param} \$request_uri;");
});

// "always" would put the year-long cache on a 500 too: the browser then keeps the broken asset.
it('caches build assets for a year only when they were served', function (): void {
    expect(nginxConfig())->toContain('add_header Cache-Control "private, max-age=31536000, immutable";')
        ->not->toContain('immutable" always;');
});
