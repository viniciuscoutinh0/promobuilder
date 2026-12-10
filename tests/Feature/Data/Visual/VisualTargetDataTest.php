<?php

declare(strict_types=1);

use App\Data\Visual\VisualTargetData;
use App\Enums\ProjectKind;

it('reads the data-src mark of a preview element', function (): void {
    $target = VisualTargetData::fromSrc('src/pages/Index.tsx:12:4', ProjectKind::App);

    expect($target->path)->toBe('src/pages/Index.tsx')
        ->and($target->line)->toBe(12)
        ->and($target->column)->toBe(4)
        ->and($target->src())->toBe('src/pages/Index.tsx:12:4');
});

it('rejects marks that do not point at a component file of the project', function (string $src): void {
    expect(VisualTargetData::fromSrc($src, ProjectKind::App))->toBeNull();
})->with([
    'outside src' => 'vite.config.tsx:1:0',
    'parent dir' => 'src/../app.config.tsx:1:0',
    'absolute' => '/src/pages/Index.tsx:1:0',
    'not jsx' => 'src/lib/utils.ts:1:0',
    'line zero' => 'src/pages/Index.tsx:0:0',
    'no column' => 'src/pages/Index.tsx:3',
    'garbage' => 'qualquer coisa',
]);

it('reads the data-deck-field mark of a text of a deck slide', function (): void {
    $target = VisualTargetData::fromSrc('src/deck.ts#slides.3.before.bullets.0', ProjectKind::Deck);

    expect($target->path)->toBe('src/deck.ts')
        ->and($target->field)->toBe('slides.3.before.bullets.0')
        ->and($target->isDeckField())->toBeTrue()
        ->and($target->src())->toBe('src/deck.ts#slides.3.before.bullets.0');
});

it('rejects deck marks that are not a plain path in deck.ts', function (string $src): void {
    expect(VisualTargetData::fromSrc($src, ProjectKind::Deck))->toBeNull();
})->with([
    'not a slide' => 'src/deck.ts#title',
    'too deep' => 'src/deck.ts#slides.0.a.b.c.d.e.f.g.h',
    'other file' => 'src/App.tsx#slides.0.title',
    'space' => 'src/deck.ts#slides.0.Meta 2024',
    'empty' => 'src/deck.ts#',
    'brackets' => 'src/deck.ts#slides[0].title',
]);

it('reads deck marks of column keys with underscores', function (): void {
    expect(VisualTargetData::fromSrc('src/deck.ts#slides.4.data.13.loja_nome', ProjectKind::Deck)?->field)->toBe('slides.4.data.13.loja_nome');
});

it('takes deck marks only in a presentation', function (): void {
    expect(VisualTargetData::fromSrc('src/deck.ts#slides.0.title', ProjectKind::App))->toBeNull();
});
