<?php

declare(strict_types=1);

use App\Enums\FileKind;
use App\Enums\FileType;

it('points old Office extensions to the format that replaces them', function (): void {
    expect(FileType::replacing('DOC'))->toBe(FileType::Docx)
        ->and(FileType::replacing('ppt'))->toBe(FileType::Pptx)
        ->and(FileType::replacing('docx'))->toBeNull()
        ->and(FileType::fromExtension('doc'))->toBeNull();
});

it('shows the model raster images and PDFs without text, never SVG', function (FileType $type, bool $hasText, bool $seen): void {
    expect($type->seenByModelAsFile($hasText))->toBe($seen);
})->with([
    'png' => [FileType::Png, false, true],
    'svg' => [FileType::Svg, false, false],
    'scanned pdf' => [FileType::Pdf, false, true],
    'pdf with text' => [FileType::Pdf, true, false],
    'docx' => [FileType::Docx, true, false],
]);

it('copies only raster images and PDFs into the app', function (): void {
    expect(FileType::Png->copyableToApp())->toBeTrue()
        ->and(FileType::Pdf->copyableToApp())->toBeTrue()
        ->and(FileType::Svg->copyableToApp())->toBeFalse()
        ->and(FileType::Xlsx->copyableToApp())->toBeFalse();
});

it('tells the kind of a file from its extension, ignoring case', function (string $extension, ?FileKind $kind): void {
    expect(FileType::fromExtension($extension)?->kind())->toBe($kind);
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
