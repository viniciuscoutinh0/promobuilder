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

it('accepts contents that match the extension and refuses the rest', function (string $extension, string $mimeType, bool $matches): void {
    expect(FileKind::fromExtension($extension)?->matchesContent($extension, $mimeType))->toBe($matches);
})->with([
    ['png', 'image/png', true],
    ['jpg', 'image/jpeg', true],
    ['png', 'text/plain', false],
    ['pdf', 'application/pdf', true],
    ['pdf', 'text/html', false],
    ['csv', 'text/plain', true],
    ['xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', true],
    ['docx', 'application/zip', true],
    ['docx', 'text/plain', false],
    ['svg', 'image/svg+xml', true],
]);
