<?php

declare(strict_types=1);

use App\Enums\FileKind;
use App\Enums\FileType;

it('knows the kind and the MIME types of every accepted extension', function (FileType $type): void {
    expect($type->kind())->toBeInstanceOf(FileKind::class)
        ->and($type->mimeTypes())->not->toBeEmpty();
})->with(FileType::cases());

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
