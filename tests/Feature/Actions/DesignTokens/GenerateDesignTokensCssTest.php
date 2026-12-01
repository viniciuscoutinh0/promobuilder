<?php

declare(strict_types=1);

use App\Actions\DesignTokens\GenerateDesignTokensCss;
use App\Exceptions\DesignTokens\InvalidDesignTokens;

function tokens(array $overrides = []): array
{
    return array_replace([
        'name' => 'Promofarma',
        'version' => 1,
        'color' => [
            'themes' => [['id' => 'claro', 'name' => 'Claro'], ['id' => 'escuro', 'name' => 'Escuro']],
            'tokens' => [
                ['name' => 'ink', 'value' => ['claro' => '#16181D', 'escuro' => '#E6EDF3'], 'usage' => 'Texto.'],
                ['name' => 'marca', 'value' => ['claro' => '#E3001B', 'escuro' => '#E3001B'], 'usage' => 'Fixo.'],
                ['name' => 'dash', 'value' => ['claro' => '#DEDED8', 'escuro' => '#3A4756'], 'usage' => 'Tracejado.'],
                ['name' => 'faint-3', 'value' => ['claro' => '#C2C6CD', 'escuro' => '{dash}'], 'usage' => 'Alias.'],
                ['name' => 'offline-ring', 'value' => ['claro' => 'rgba(0,0,0,.06)', 'escuro' => 'rgba(255,255,255,.10)'], 'usage' => 'Anel.'],
            ],
        ],
        'type' => ['families' => ['sans' => "'IBM Plex Sans',sans-serif", 'display' => "'Space Grotesk',sans-serif", 'mono' => "'IBM Plex Mono',monospace"]],
        'spacing' => ['tokens' => [['name' => 'espaco-4', 'value' => '4px']]],
        'radius' => ['tokens' => [['name' => 'radius', 'value' => '16px'], ['name' => 'radius-sm', 'value' => '11px']]],
        'shadow' => ['tokens' => [['name' => 'shadow', 'value' => ['claro' => '0 3px 14px rgba(20,24,29,.06)', 'escuro' => '0 3px 14px rgba(0,0,0,.55)']]]],
    ], $overrides);
}

it('writes the light theme as the default variables, prefixed so they never clash with shadcn', function (): void {
    $css = app(GenerateDesignTokensCss::class)->handle(tokens());

    expect($css)
        ->toContain('--pf-ink: #16181D;')
        ->toContain('--pf-marca: #E3001B;')
        ->toContain('--pf-offline-ring: rgba(0,0,0,.06);')
        ->toContain('--pf-espaco-4: 4px;')
        ->toContain('--pf-radius-sm: 11px;')
        ->toContain('--pf-shadow: 0 3px 14px rgba(20,24,29,.06);')
        ->toContain("--pf-font-sans: 'IBM Plex Sans',sans-serif;")
        ->toContain("--pf-font-display: 'Space Grotesk',sans-serif;");
});

it('switches to the dark theme by data-tema, or by the system when no theme was chosen', function (): void {
    $css = app(GenerateDesignTokensCss::class)->handle(tokens());

    expect($css)
        ->toContain(':root[data-tema="escuro"] {')
        ->toContain('@media (prefers-color-scheme: dark)')
        ->toContain(':root:not([data-tema="claro"]) {')
        ->toContain('--pf-ink: #E6EDF3;')
        ->toContain('--pf-faint-3: var(--pf-dash);')
        ->toContain('--pf-shadow: 0 3px 14px rgba(0,0,0,.55);')
        // Fixed tokens and theme-free families are written once, not again in the dark blocks.
        ->and(substr_count($css, '--pf-marca:'))->toBe(1)
        ->and(substr_count($css, '--pf-radius-sm:'))->toBe(1);
});

it('exposes every color to Tailwind as pf-<name>', function (): void {
    $css = app(GenerateDesignTokensCss::class)->handle(tokens());

    expect($css)
        ->toContain('@theme inline {')
        ->toContain('--color-pf-ink: var(--pf-ink);')
        ->toContain('--color-pf-faint-3: var(--pf-faint-3);');
});

it('rejects tokens it cannot turn into CSS', function (array $overrides, string $message): void {
    expect(fn () => app(GenerateDesignTokensCss::class)->handle(tokens($overrides)))
        ->toThrow(InvalidDesignTokens::class, $message);
})->with([
    'alias of a missing token' => [['color' => ['themes' => [['id' => 'claro']], 'tokens' => [['name' => 'a', 'value' => '{nada}']]]], 'nada'],
    'name with spaces' => [['color' => ['themes' => [['id' => 'claro']], 'tokens' => [['name' => 'a b', 'value' => '#fff']]]], 'a b'],
    'value that closes the rule' => [['color' => ['themes' => [['id' => 'claro']], 'tokens' => [['name' => 'a', 'value' => '#fff;} body{']]]], 'a'],
    'no color tokens' => [['color' => []], 'color'],
]);

it('accepts the snapshot shipped with the platform', function (): void {
    $tokens = json_decode((string) file_get_contents(resource_path('design-tokens/tokens.json')), true);

    expect(app(GenerateDesignTokensCss::class)->handle($tokens))->toContain('--pf-marca: #E3001B;');
});
