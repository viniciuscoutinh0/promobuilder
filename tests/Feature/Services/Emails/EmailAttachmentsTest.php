<?php

declare(strict_types=1);

use App\Services\Emails\EmailAttachments;
use Illuminate\Support\Facades\Storage;

function tinyPng(): string
{
    return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
}

function tinyXlsx(): string
{
    $path = temporaryFile('xlsx-');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
    $zip->addFromString('xl/workbook.xml', '<workbook/>');
    $zip->close();

    return (string) file_get_contents($path);
}

it('takes a file whose content matches its extension', function (string $filename, Closure $contents, ?string $refusal): void {
    $result = app(EmailAttachments::class)->refusal([['filename' => $filename, 'contents' => $contents()]]);

    $refusal === null ? expect($result)->toBeNull() : expect($result)->toContain($refusal);
})->with([
    'pdf' => ['nota.pdf', fn (): string => "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF", null],
    'png' => ['logo.PNG', fn (): string => tinyPng(), null],
    'csv' => ['vendas.csv', fn (): string => "loja,total\n1,100\n", null],
    'xlsx' => ['vendas.xlsx', fn (): string => tinyXlsx(), null],
    'program renamed to pdf' => ['nota.pdf', fn (): string => "MZ\x90\x00\x03\x00\x00\x00\x04\x00", 'is not a .pdf'],
    'png renamed to pdf' => ['nota.pdf', fn (): string => tinyPng(), 'is not a .pdf'],
    'other extension' => ['script.exe', fn (): string => 'x', 'only pdf, png'],
    'no extension' => ['nota', fn (): string => 'x', 'only pdf, png'],
    'over 5 MB' => ['vendas.csv', fn (): string => str_repeat('a', EmailAttachments::MAX_TOTAL_BYTES + 1), 'up to 5 MB'],
]);

it('names a file without folders or characters a mail client would trip on', function (string $filename, string $safe): void {
    Storage::fake('local');

    expect(app(EmailAttachments::class)->store('send-1', [['filename' => $filename, 'contents' => 'x']])[0]['filename'])->toBe($safe);
})->with([
    ['../../etc/passwd.pdf', 'passwd.pdf'],
    ["nota\r\nfiscal:1.pdf", 'nota_fiscal_1.pdf'],
    ['C:\\docs\\relatório.pdf', 'relatório.pdf'],
    'long, keeping the extension' => [str_repeat('a', 200).'.pdf', str_repeat('a', 146).'.pdf'],
]);

it('keeps the files of a send until they are forgotten', function (): void {
    Storage::fake('local');
    $attachments = app(EmailAttachments::class);

    $logged = $attachments->store('send-1', [['filename' => 'nota.pdf', 'contents' => '%PDF-1.4']]);

    expect($logged)->toBe([['filename' => 'nota.pdf', 'size' => 8]])
        ->and(Storage::disk('local')->allFiles())->toHaveCount(1);

    $attachments->forget('send-1');
    expect(Storage::disk('local')->allFiles())->toBe([]);
});
