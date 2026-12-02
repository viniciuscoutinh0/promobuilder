<?php

declare(strict_types=1);

use App\Enums\FileKind;

it('tells the kind of a file from its extension, ignoring case', function (string $extension, ?FileKind $kind): void {
    expect(FileKind::fromExtension($extension))->toBe($kind);
})->with([
    ['xlsx', FileKind::Spreadsheet],
    ['CSV', FileKind::Spreadsheet],
    ['docx', FileKind::Document],
    ['pptx', FileKind::Presentation],
    ['pdf', FileKind::Pdf],
    ['JPG', FileKind::Image],
    ['svg', FileKind::Image],
    ['doc', null],
    ['ppt', null],
    ['exe', null],
]);

it('lists every accepted extension', function (): void {
    expect(FileKind::extensions())->toContain('xlsx', 'docx', 'pptx', 'pdf', 'png')
        ->not->toContain('doc', 'ppt');
});

it('treats only SVG as a vector image, ignoring case', function (): void {
    expect(FileKind::isVectorImage('SVG'))->toBeTrue()
        ->and(FileKind::isVectorImage('png'))->toBeFalse();
});
