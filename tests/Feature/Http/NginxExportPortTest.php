<?php

declare(strict_types=1);

use App\Services\Decks\DeckContract;
use App\Services\Exports\ExporterClient;

// The export token's header (the deck contract) must reach Laravel only through the export port
// ExporterClient calls. nginx cannot read the contract, so this reads its config against it.

function nginxExportConfig(): string
{
    return (string) file_get_contents(base_path('.docker/nginx/default.conf'));
}

it('refuses the export header on every port of the apps server but the export port', function (): void {
    $variable = '$http_'.strtolower(str_replace('-', '_', DeckContract::exportTokenHeader()));
    $port = ExporterClient::NGINX_EXPORT_PORT;

    expect(nginxExportConfig())
        ->toContain("listen {$port};")
        ->toContain("map \"\$server_port:{$variable}\" \$pb_export_refused {\n    \"~^{$port}:\" \"\";\n    \"~^[0-9]+:$\" \"\";\n    default 1;\n}")
        ->toMatch('/listen '.$port.';\s*server_name[^\n]*\n\s*\n\s*if \(\$pb_export_refused\) \{\s*return 400;\s*\}/');
});

it('decides the export header in that one place, not per location', function (): void {
    $param = 'HTTP_'.strtoupper(str_replace('-', '_', DeckContract::exportTokenHeader()));

    expect(nginxExportConfig())->not->toContain($param);
});
