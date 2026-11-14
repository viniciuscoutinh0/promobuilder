<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->root = sys_get_temp_dir().'/promobuilder-tokens-'.uniqid();
    File::ensureDirectoryExists($this->root.'/template/src');
    File::put($this->root.'/tokens.json', json_encode([
        'name' => 'Promofarma',
        'color' => ['themes' => [['id' => 'claro']], 'tokens' => [['name' => 'marca', 'value' => '#E3001B']]],
    ]));
    config()->set('promobuilder.template_path', $this->root.'/template');
    config()->set('promobuilder.design_tokens.snapshot_path', $this->root.'/tokens.json');
});

afterEach(function (): void {
    File::deleteDirectory($this->root);
});

it('writes the template CSS from the snapshot', function (): void {
    $this->artisan('promobuilder:sync-design-tokens')->assertSuccessful();

    expect(File::get($this->root.'/template/src/design-tokens.css'))->toContain('--pf-marca: #E3001B;');
});

it('only checks with --check, failing while the CSS is out of date', function (): void {
    $this->artisan('promobuilder:sync-design-tokens --check')->assertFailed();
    expect(File::exists($this->root.'/template/src/design-tokens.css'))->toBeFalse();

    $this->artisan('promobuilder:sync-design-tokens')->assertSuccessful();
    $this->artisan('promobuilder:sync-design-tokens --check')->assertSuccessful();
});

it('fails with the reason when the snapshot is invalid', function (): void {
    File::put($this->root.'/tokens.json', '{"color": {}}');

    $this->artisan('promobuilder:sync-design-tokens')
        ->expectsOutputToContain('color')
        ->assertFailed();
});

it('keeps the template CSS in sync with the shipped snapshot', function (): void {
    config()->set('promobuilder.template_path', resource_path('project-template'));
    config()->set('promobuilder.design_tokens.snapshot_path', resource_path('design-tokens/tokens.json'));

    $this->artisan('promobuilder:sync-design-tokens --check')->assertSuccessful();
});
