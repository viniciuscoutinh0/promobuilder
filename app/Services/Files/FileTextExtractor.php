<?php

declare(strict_types=1);

namespace App\Services\Files;

use App\Data\Files\ExtractedFileData;
use App\Enums\FileKind;
use App\Enums\FileType;
use App\Exceptions\Files\UnreadableFile;
use DOMDocument;
use DOMElement;
use DOMXPath;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Smalot\PdfParser\Parser as PdfParser;
use ZipArchive;

/**
 * Turns a project file into text the agent reads (docs/design.md, "Arquivos do projeto"; ADR 0007):
 * spreadsheets into sheets, headers and sample rows; Word and PowerPoint into markdown; PDF into
 * text per page. Images have no text.
 */
final readonly class FileTextExtractor
{
    /**
     * Rows of each sheet shown to the agent; the whole sheet is read only to import it.
     */
    private const int SAMPLE_ROWS = 20;

    /**
     * Text kept per file: enough for a long briefing, small enough for the database and a prompt.
     */
    private const int MAX_CHARS = 500_000;

    public function extract(string $path, FileType $type): ExtractedFileData
    {
        $data = match ($type->kind()) {
            FileKind::Spreadsheet => $this->spreadsheet($path, $type),
            FileKind::Document => $this->document($path),
            FileKind::Presentation => $this->presentation($path),
            FileKind::Pdf => $this->pdf($path),
            FileKind::Image => $this->image($path, $type),
        };

        return $data->content === null || mb_strlen($data->content) <= self::MAX_CHARS
            ? $data
            : new ExtractedFileData($data->summary, mb_substr($data->content, 0, self::MAX_CHARS)."\n\n[Texto cortado: o arquivo é maior que o limite.]");
    }

    /**
     * Every non-empty row of each sheet, header first, keyed by sheet title: what import_spreadsheet seeds.
     *
     * @return array<string, list<list<string>>>
     */
    public function sheets(string $path, string $extension): array
    {
        $sheets = [];

        foreach ($this->book($path, FileType::from(strtolower($extension)))->getAllSheets() as $sheet) {
            $sheets[$sheet->getTitle()] = $this->rows($sheet);
        }

        return $sheets;
    }

    /**
     * Loads a workbook after checking its declared size, so a sheet that claims a million rows (or
     * a cell at the far corner) is refused before it fills the memory.
     *
     * @throws UnreadableFile
     */
    private function book(string $path, FileType $type): Spreadsheet
    {
        $reader = IOFactory::createReader($type->spreadsheetReader() ?? 'Xlsx');
        $limit = (int) config('promobuilder.files.max_sheet_cells');

        foreach ($reader->listWorksheetInfo($path) as $info) {
            if ((int) $info['totalRows'] * (int) $info['totalColumns'] > $limit) {
                throw UnreadableFile::tooLarge("sheet {$info['worksheetName']} has {$info['totalRows']} rows and {$info['totalColumns']} columns");
            }
        }

        // Formats are kept: they tell a date from a number.
        return $reader->load($path);
    }

    private function spreadsheet(string $path, FileType $type): ExtractedFileData
    {
        $book = $this->book($path, $type);
        $parts = [];
        $sheets = [];

        foreach ($book->getAllSheets() as $sheet) {
            $rows = $this->rows($sheet);
            $count = max(0, count($rows) - 1);
            $sheets[] = "{$sheet->getTitle()} ({$count} linhas)";
            $parts[] = ExtractedText::section(ExtractedText::sheet($sheet->getTitle())." ({$count} linhas de dados)", $this->markdownTable(array_slice($rows, 0, self::SAMPLE_ROWS + 1)))
                .($count > self::SAMPLE_ROWS ? "\n\n[Mostrando ".self::SAMPLE_ROWS." de {$count} linhas.]" : '');
        }

        return new ExtractedFileData('Planilha · abas: '.implode(', ', $sheets), implode("\n\n", $parts));
    }

    /**
     * @return list<list<string>> the non-empty rows of a sheet, header first: dates in ISO 8601
     *                            (as the app stores them), numbers and text as their raw values
     */
    private function rows(Worksheet $sheet): array
    {
        $rows = [];

        foreach ($sheet->getRowIterator() as $row) {
            $cells = [];

            foreach ($row->getCellIterator() as $cell) {
                $cells[] = $this->value($cell);
            }

            if (implode('', $cells) !== '') {
                $rows[] = $cells;
            }
        }

        return $rows;
    }

    private function value(Cell $cell): string
    {
        $value = $cell->getCalculatedValue();

        if (is_numeric($value) && ExcelDate::isDateTime($cell)) {
            $date = ExcelDate::excelToDateTimeObject((float) $value);

            return $date->format('H:i:s') === '00:00:00' ? $date->format('Y-m-d') : $date->format('Y-m-d H:i:s');
        }

        return trim(is_bool($value) ? ($value ? '1' : '0') : (string) $value);
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function markdownTable(array $rows): string
    {
        if ($rows === []) {
            return '(aba vazia)';
        }

        $line = fn (array $cells): string => '| '.implode(' | ', array_map(fn (string $cell): string => str_replace(['|', "\n"], ['\|', ' '], $cell), $cells)).' |';
        $header = array_shift($rows);

        return implode("\n", [$line($header), $line(array_fill(0, count($header), '---')), ...array_map($line, $rows)]);
    }

    private function document(string $path): ExtractedFileData
    {
        $xpath = $this->xml($path, 'word/document.xml', ['w' => 'http://schemas.openxmlformats.org/wordprocessingml/2006/main']);
        $lines = [];
        $title = null;

        foreach ($xpath->query('//w:body/w:p | //w:body/w:tbl') ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            if ($node->localName === 'tbl') {
                $rows = [];

                foreach ($xpath->query('.//w:tr', $node) ?: [] as $row) {
                    $rows[] = array_map(fn ($cell): string => trim($cell->textContent), iterator_to_array($xpath->query('.//w:tc', $row) ?: []));
                }

                $lines[] = $this->markdownTable($rows);

                continue;
            }

            $text = trim(implode('', array_map(fn ($run): string => $run->textContent, iterator_to_array($xpath->query('.//w:t', $node) ?: []))));

            if ($text === '') {
                continue;
            }

            $style = (string) $xpath->evaluate('string(.//w:pStyle/@w:val)', $node);
            $level = preg_match('/^(?:Heading|T[ií]tulo)\s*([1-6])$/iu', $style, $match) === 1 ? (int) $match[1] : (strcasecmp($style, 'Title') === 0 ? 1 : 0);
            $title ??= $level > 0 ? $text : null;
            $lines[] = $level > 0 ? ExtractedText::heading($level, $text) : $text;
        }

        $first = $title ?? ($lines[0] ?? '');

        return new ExtractedFileData('Documento · '.mb_strimwidth($first, 0, 80, '…'), implode("\n\n", $lines));
    }

    private function presentation(string $path): ExtractedFileData
    {
        $zip = $this->zip($path);
        $slides = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);

            if (preg_match('#^ppt/slides/slide(\d+)\.xml$#', $name, $match) === 1) {
                $slides[(int) $match[1]] = $name;
            }
        }

        ksort($slides);
        $zip->close();
        $parts = [];

        foreach ($slides as $number => $name) {
            $xpath = $this->xml($path, $name, ['a' => 'http://schemas.openxmlformats.org/drawingml/2006/main']);
            $paragraphs = [];

            foreach ($xpath->query('//a:p') ?: [] as $paragraph) {
                $text = trim(implode('', array_map(fn ($run): string => $run->textContent, iterator_to_array($xpath->query('.//a:t', $paragraph) ?: []))));

                if ($text !== '') {
                    $paragraphs[] = $text;
                }
            }

            $parts[] = ExtractedText::section(ExtractedText::slide($number), implode("\n", $paragraphs));
        }

        return new ExtractedFileData('Apresentação · '.count($slides).(count($slides) === 1 ? ' slide' : ' slides'), implode("\n\n", $parts));
    }

    private function pdf(string $path): ExtractedFileData
    {
        $pages = (new PdfParser)->parseFile($path)->getPages();
        $parts = [];

        foreach ($pages as $number => $page) {
            $text = trim($page->getText());

            if ($text !== '') {
                $parts[] = ExtractedText::section(ExtractedText::page($number + 1), $text);
            }
        }

        // A scanned PDF has no text layer: the model reads it as a document instead.
        $count = count($pages).(count($pages) === 1 ? ' página' : ' páginas');

        return $parts === []
            ? new ExtractedFileData("PDF · {$count}, sem texto (digitalizado)", null)
            : new ExtractedFileData("PDF · {$count}", implode("\n\n", $parts));
    }

    private function image(string $path, FileType $type): ExtractedFileData
    {
        $size = $type->isMarkup() ? false : @getimagesize($path);

        return new ExtractedFileData($size === false ? 'Imagem' : "Imagem · {$size[0]}×{$size[1]}", null);
    }

    /**
     * @param  array<string, string>  $namespaces
     */
    private function xml(string $path, string $entry, array $namespaces): DOMXPath
    {
        $zip = $this->zip($path);
        $size = $zip->statName($entry)['size'] ?? null;

        if ($size === null) {
            $zip->close();

            throw UnreadableFile::missingPart($entry);
        }

        // A zip bomb declares a small file that expands to gigabytes: refuse before reading it.
        if ($size > (int) config('promobuilder.files.max_entry_bytes')) {
            $zip->close();

            throw UnreadableFile::tooLarge("{$entry} expands to {$size} bytes");
        }

        $contents = (string) $zip->getFromName($entry);
        $zip->close();

        $document = new DOMDocument;
        // An Office file is untrusted input: no network access, and entities stay unsubstituted
        // (no LIBXML_NOENT), so neither external nor nested entities are expanded.
        $document->loadXML($contents, LIBXML_NONET);
        $xpath = new DOMXPath($document);

        foreach ($namespaces as $prefix => $uri) {
            $xpath->registerNamespace($prefix, $uri);
        }

        return $xpath;
    }

    private function zip(string $path): ZipArchive
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw UnreadableFile::notOffice();
        }

        return $zip;
    }
}
