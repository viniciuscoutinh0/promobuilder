<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

/**
 * Flux variants the views must ask for (.ai/rules/views.md): icons solid or mini, never the outline
 * default; selects as listbox, never the native select; person avatars as circles.
 *
 * @return array<string, string>
 */
function bladeViews(): array
{
    $views = [];

    foreach (Finder::create()->files()->in(resource_path('views'))->name('*.blade.php') as $file) {
        $views[$file->getRelativePathname()] = $file->getContents();
    }

    return $views;
}

it('renders standalone icons with an explicit solid, mini or micro variant', function (): void {
    foreach (bladeViews() as $path => $contents) {
        preg_match_all('/<flux:icon(?:\.[a-z0-9-]+\b|\s)(?:->|[^>])*>/', $contents, $matches);

        foreach ($matches[0] as $tag) {
            expect($tag)->toMatch('/\bvariant="(solid|mini|micro)"/', "{$path}: {$tag}");
        }
    }
});

it('gives outline-default navigation items and tabs a mini icon', function (): void {
    foreach (bladeViews() as $path => $contents) {
        preg_match_all('/<flux:(?:(?:navbar|navlist|sidebar|command)\.item|tab)\b[^>]*\bicon="[^>]*>/', $contents, $matches);

        foreach ($matches[0] as $tag) {
            expect($tag)->toMatch('/icon:variant="mini"/', "{$path}: {$tag}");
        }
    }
});

it('never asks for the outline icon variant', function (): void {
    foreach (bladeViews() as $path => $contents) {
        expect($contents)->not->toMatch('/icon(?:-trailing)?:variant="[^"]*outline/', $path)
            ->and($contents)->not->toMatch('/<flux:icon\b[^>]*variant="[^"]*outline/', $path);
    }
});

it('renders every select as a listbox', function (): void {
    foreach (bladeViews() as $path => $contents) {
        preg_match_all('/<flux:select(?:\s+[^\s=>"]+(?:="[^"]*")?)*\s*>/', $contents, $matches);
        expect($matches[0])->toHaveCount(preg_match_all('/<flux:select\s/', $contents), "{$path}: a select tag the check cannot read");

        foreach ($matches[0] as $tag) {
            expect($tag)->toMatch('/\bvariant="listbox"/', "{$path}: {$tag}");
        }
    }
});

it('draws every person avatar as a circle', function (): void {
    foreach (bladeViews() as $path => $contents) {
        preg_match_all('/<flux:(?:avatar|profile|sidebar\.profile)\b(?:->|[^>])*>/', $contents, $matches);

        foreach ($matches[0] as $tag) {
            // A person's avatar shows a name, initials or a photo; an icon avatar (a file kind) is not one.
            if (str_starts_with($tag, '<flux:avatar') && ! preg_match('/\s:?(?:name|initials|src)=/', $tag)) {
                continue;
            }

            expect($tag)->toMatch('/\scircle\b/', "{$path}: {$tag}");
        }
    }
});

it('shows a circle avatar beside each person in a select', function (): void {
    foreach (bladeViews() as $path => $contents) {
        preg_match_all('/<flux:select\.option\b(?:->|[^>])*>(.*?)<\/flux:select\.option>/s', $contents, $matches);

        foreach ($matches[1] as $option) {
            if (preg_match('/\$(?:user|candidate|person|member)->name\b/', $option)) {
                expect($option)->toMatch('/<flux:avatar\b[^>]*\scircle\b/', "{$path}: {$option}");
            }
        }
    }
});
