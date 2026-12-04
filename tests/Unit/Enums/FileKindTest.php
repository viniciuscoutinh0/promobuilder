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

it('names the accepted formats as people call them', function (): void {
    expect(FileKind::acceptedFormats())->toBe('Excel, Word, PowerPoint, PDF ou imagens');
});
