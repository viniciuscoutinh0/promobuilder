<?php

declare(strict_types=1);

use App\Enums\ProjectKind;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->root = temporaryDirectory('promobuilder-tokens-');
    File::ensureDirectoryExists($this->root.'/template/src');
    File::put($this->root.'/tokens.json', json_encode([
        'name' => 'Promofarma',
        'color' => ['themes' => [['id' => 'claro']], 'tokens' => [['name' => 'marca', 'value' => '#E3001B']]],
    ]));
    config()->set('promobuilder.templates.app', $this->root.'/template');
    config()->set('promobuilder.design_tokens.snapshot_path', $this->root.'/tokens.json');
});

it('writes the CSS of the template from the snapshot', function (): void {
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
    config()->set('promobuilder.templates.app', resource_path('project-template'));
    config()->set('promobuilder.design_tokens.snapshot_path', resource_path('design-tokens/tokens.json'));

    $this->artisan('promobuilder:sync-design-tokens --check')->assertSuccessful();
});

it('writes the token CSS every kind sharing the app stylesheet uses', function (): void {
    $sharing = array_filter(ProjectKind::cases(), fn (ProjectKind $kind): bool => in_array('src/index.css', $kind->sharedTemplateFiles(), true));

    expect($sharing)->not->toBeEmpty();

    foreach ($sharing as $kind) {
        expect($kind->sharedTemplateFiles())->toContain(config('promobuilder.design_tokens.css_file'));
    }
});

it('loads the first font of every family of the shipped snapshot in the template', function (string $template): void {
    $tokens = json_decode(File::get(resource_path('design-tokens/tokens.json')), true);
    $html = File::get(resource_path("{$template}/index.html"));

    foreach ($tokens['type']['families'] as $stack) {
        $font = trim(explode(',', $stack)[0], " '\"");

        expect($html)->toContain('family='.str_replace(' ', '+', $font).':');
    }
})->with(['project-template', 'deck-template']);

it('references only tokens of the shipped snapshot in the templates and the agent skills', function (): void {
    $tokens = json_decode(File::get(resource_path('design-tokens/tokens.json')), true);
    $variables = collect(['color', 'spacing', 'radius', 'shadow'])
        ->flatMap(fn (string $family): array => array_column($tokens[$family]['tokens'], 'name'))
        ->merge(array_map(fn (string $family): string => "font-{$family}", array_keys($tokens['type']['families'])));
    $colors = array_column($tokens['color']['tokens'], 'name');

    $files = collect(File::allFiles(resource_path('project-template/src')))
        ->merge(File::allFiles(resource_path('deck-template/src')))
        ->merge(File::allFiles(resource_path('agent-skills')))
        ->reject(fn (SplFileInfo $file): bool => $file->getFilename() === 'design-tokens.css');

    $unknown = $files->flatMap(function (SplFileInfo $file) use ($variables, $colors): array {
        $contents = File::get($file->getPathname());
        preg_match_all('/--pf-([a-z0-9-]+)/', $contents, $variableMatches);
        preg_match_all('/\b[a-z]+-pf-([a-z0-9]+(?:-[a-z0-9]+)*)/', $contents, $classMatches);

        return array_merge(
            array_map(fn (string $name): string => "{$file->getFilename()}: --pf-{$name}", array_diff($variableMatches[1], $variables->all())),
            array_map(fn (string $name): string => "{$file->getFilename()}: pf-{$name}", array_diff($classMatches[1], $colors)),
        );
    });

    expect($unknown->unique()->values()->all())->toBe([]);
});
