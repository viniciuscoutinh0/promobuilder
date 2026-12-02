<?php

declare(strict_types=1);

use App\Enums\FileKind;
use App\Exceptions\Files\UnreadableFile;
use App\Services\Files\FileTextExtractor;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(fn () => $this->dir = sys_get_temp_dir().'/extract-'.uniqid().'-');

afterEach(fn () => array_map('unlink', glob($this->dir.'*') ?: []));

/**
 * @param  array<string, string>  $entries
 */
function officeFile(string $path, array $entries): string
{
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE);

    foreach ($entries as $name => $contents) {
        $zip->addFromString($name, $contents);
    }

    $zip->close();

    return $path;
}

it('reads a spreadsheet as sheets with headers and sample rows', function (): void {
    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet()->setTitle('Lojas');
    $sheet->fromArray([['Loja', 'Meta'], ['Centro', 1000], ['Norte', 2500]]);
    (new Xlsx($book))->save($path = $this->dir.'metas.xlsx');

    $data = app(FileTextExtractor::class)->extract($path, FileKind::Spreadsheet, 'xlsx');

    expect($data->summary)->toBe('Planilha · abas: Lojas (2 linhas)')
        ->and($data->content)->toContain('## Aba: Lojas (2 linhas de dados)')
        ->toContain('| Loja | Meta |')
        ->toContain('| Norte | 2500 |');
});

it('shows a sample of a long sheet and says so', function (): void {
    file_put_contents($path = $this->dir.'itens.csv', "item\n".implode("\n", range(1, 30)));

    $data = app(FileTextExtractor::class)->extract($path, FileKind::Spreadsheet, 'csv');

    expect($data->content)->toContain('[Mostrando 20 de 30 linhas.]')
        ->not->toContain('| 25 |');
});

it('reads a Word document as markdown, with headings and tables', function (): void {
    $w = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';
    $path = officeFile($this->dir.'briefing.docx', ['word/document.xml' => "<w:document {$w}><w:body>"
        .'<w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>Controle de trocas</w:t></w:r></w:p>'
        .'<w:p><w:r><w:t>O balconista registra </w:t></w:r><w:r><w:t>cada troca.</w:t></w:r></w:p>'
        .'<w:tbl><w:tr><w:tc><w:p><w:r><w:t>Campo</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>Tipo</w:t></w:r></w:p></w:tc></w:tr>'
        .'<w:tr><w:tc><w:p><w:r><w:t>Loja</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>Texto</w:t></w:r></w:p></w:tc></w:tr></w:tbl>'
        .'</w:body></w:document>']);

    $data = app(FileTextExtractor::class)->extract($path, FileKind::Document, 'docx');

    expect($data->summary)->toBe('Documento · Controle de trocas')
        ->and($data->content)->toContain('# Controle de trocas')
        ->toContain('O balconista registra cada troca.')
        ->toContain('| Loja | Texto |');
});

it('reads a PowerPoint deck slide by slide, in order', function (): void {
    $a = 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"';
    $slide = fn (string $text): string => "<p:sld xmlns:p=\"x\" {$a}><a:p><a:r><a:t>{$text}</a:t></a:r></a:p></p:sld>";
    $path = officeFile($this->dir.'deck.pptx', [
        'ppt/slides/slide10.xml' => $slide('Fim'),
        'ppt/slides/slide2.xml' => $slide('Telas'),
        'ppt/slides/slide1.xml' => $slide('Objetivo'),
    ]);

    $data = app(FileTextExtractor::class)->extract($path, FileKind::Presentation, 'pptx');

    expect($data->summary)->toBe('Apresentação · 3 slides')
        ->and($data->content)->toMatch('/## Slide 1\s+Objetivo.*## Slide 2\s+Telas.*## Slide 10\s+Fim/s');
});

it('gives an image no text, only its size', function (): void {
    $image = imagecreatetruecolor(40, 20);
    imagepng($image, $path = $this->dir.'tela.png');

    $data = app(FileTextExtractor::class)->extract($path, FileKind::Image, 'png');

    expect($data->summary)->toBe('Imagem · 40×20')
        ->and($data->content)->toBeNull();
});

it('reads the text of a PDF page by page', function (): void {
    $path = $this->dir.'regras.pdf';
    file_put_contents($path, minimalPdf('Regras da troca'));

    $data = app(FileTextExtractor::class)->extract($path, FileKind::Pdf, 'pdf');

    expect($data->summary)->toBe('PDF · 1 página')
        ->and($data->content)->toContain('## Página 1')
        ->toContain('Regras da troca');
});

/**
 * A one-page PDF with a line of text, small enough to build inline.
 */
function minimalPdf(string $text): string
{
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 144] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        null,
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    $stream = "BT /F1 18 Tf 20 60 Td ({$text}) Tj ET";
    $objects[3] = '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream";
    $pdf = "%PDF-1.4\n";
    $offsets = [];

    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
    }

    $xref = strlen($pdf);
    $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";

    foreach ($offsets as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }

    return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
}

it('gives dates in ISO 8601 and numbers as their raw values', function (): void {
    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet()->setTitle('Trocas');
    $sheet->fromArray([['Data', 'Valor']]);
    $sheet->setCellValue('A2', Date::PHPToExcel(new DateTimeImmutable('2026-01-15')));
    $sheet->getStyle('A2')->getNumberFormat()->setFormatCode('dd/mm/yyyy');
    $sheet->setCellValue('B2', 0.25);
    $sheet->getStyle('B2')->getNumberFormat()->setFormatCode('0%');
    (new Xlsx($book))->save($path = $this->dir.'trocas.xlsx');

    expect(app(FileTextExtractor::class)->sheets($path, 'xlsx')['Trocas'])->toBe([['Data', 'Valor'], ['2026-01-15', '0.25']]);
});

it('refuses a sheet that claims more cells than the limit, before loading it', function (): void {
    config()->set('promobuilder.files.max_sheet_cells', 10);
    file_put_contents($path = $this->dir.'grande.csv', implode("\n", array_fill(0, 6, 'a,b')));

    app(FileTextExtractor::class)->extract($path, FileKind::Spreadsheet, 'csv');
})->throws(UnreadableFile::class, 'too large');

it('refuses an Office file whose part expands beyond the limit (zip bomb)', function (): void {
    config()->set('promobuilder.files.max_entry_bytes', 1000);
    $path = officeFile($this->dir.'bomba.docx', ['word/document.xml' => str_repeat('<w:p/>', 1000)]);

    app(FileTextExtractor::class)->extract($path, FileKind::Document, 'docx');
})->throws(UnreadableFile::class, 'expands to');
