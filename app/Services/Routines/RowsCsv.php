<?php

declare(strict_types=1);

namespace App\Services\Routines;

/**
 * The rows a routine read as a CSV file that Excel in pt-BR opens as it is: UTF-8 with a BOM, and
 * a text that starts like a formula kept as text.
 */
final readonly class RowsCsv
{
    private const string BOM = "\u{FEFF}";

    /**
     * @param  non-empty-list<array<string, mixed>>  $rows
     */
    public function from(array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, array_keys($rows[0]), escape: '');
        foreach ($rows as $row) {
            fputcsv($out, array_map($this->cell(...), array_values($row)), escape: '');
        }
        rewind($out);

        return self::BOM.stream_get_contents($out);
    }

    private function cell(mixed $value): mixed
    {
        if (is_array($value)) {
            return json_encode($value);
        }

        // A cell starting with = + - @ would run as a formula in a spreadsheet.
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'{$value}" : $value;
    }
}
