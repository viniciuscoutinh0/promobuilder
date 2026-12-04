<?php

declare(strict_types=1);

use App\Enums\FileType;
use App\Services\Files\FileContentCheck;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

/**
 * This process's folder for the test files, removed after each test.
 */
function contentCheckFolder(): string
{
    return sys_get_temp_dir().'/file-content-check-'.getmypid();
}

beforeEach(fn () => File::ensureDirectoryExists(contentCheckFolder()));

afterEach(fn () => File::deleteDirectory(contentCheckFolder()));

/**
 * A real upload: its MIME type comes from the bytes (fake uploads report it from the name).
 */
function uploadWith(string $name, string $bytes): UploadedFile
{
    file_put_contents($path = tempnam(contentCheckFolder(), 'upload-'), $bytes);

    return new UploadedFile($path, $name, null, null, true);
}

/**
 * A zip holding one entry, as a renamed archive or a bare Office package would.
 */
function zipWith(string $entry): string
{
    $zip = new ZipArchive;
    $zip->open($path = tempnam(contentCheckFolder(), 'zip-'), ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString($entry, '<x/>');
    $zip->close();

    return (string) file_get_contents($path);
}

it('accepts contents that match the extension', function (string $name, string $bytes): void {
    expect(app(FileContentCheck::class)->matches(uploadWith($name, $bytes), FileType::from(pathinfo($name, PATHINFO_EXTENSION))))->toBeTrue();
})->with([
    'png' => ['logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==')],
    'csv' => ['lojas.csv', "loja;meta\nCentro;1000\n"],
    'pdf' => ['manual.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"],
    'svg' => ['icone.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'],
]);

it('accepts a real Word document', function (): void {
    $docx = new UploadedFile(base_path('tests/evals/fixtures/briefing-metas.docx'), 'briefing.docx', null, null, true);

    expect(app(FileContentCheck::class)->matches($docx, FileType::Docx))->toBeTrue();
});

it('accepts an Office package read as a plain zip when it holds the part its extension names', function (): void {
    expect(app(FileContentCheck::class)->matches(uploadWith('slides.pptx', zipWith('ppt/presentation.xml')), FileType::Pptx))->toBeTrue();
});

it('refuses contents that are not what the extension says', function (string $name, string $bytes): void {
    expect(app(FileContentCheck::class)->matches(uploadWith($name, $bytes), FileType::from(pathinfo($name, PATHINFO_EXTENSION))))->toBeFalse();
})->with([
    'text as png' => ['tela.png', 'só texto, não uma imagem'],
    'html as pdf' => ['manual.pdf', '<html><body>oi</body></html>'],
    'text as docx' => ['briefing.docx', 'só texto'],
]);

it('refuses any zip renamed to an Office extension', function (): void {
    expect(app(FileContentCheck::class)->matches(uploadWith('briefing.docx', zipWith('fotos/praia.txt')), FileType::Docx))->toBeFalse()
        ->and(app(FileContentCheck::class)->matches(uploadWith('slides.pptx', zipWith('word/document.xml')), FileType::Pptx))->toBeFalse();
});
