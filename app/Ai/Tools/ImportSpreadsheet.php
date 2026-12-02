<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Enums\FileKind;
use App\Exceptions\Files\InvalidSpreadsheetImport;
use App\Exceptions\Workspace\WorkspaceException;
use App\Models\Project;
use App\Queries\Files\ProjectFileByNameQuery;
use App\Services\Files\FileTextExtractor;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Throwable;

/**
 * Turns a sheet of an uploaded spreadsheet into a seed migration of the app's database
 * (docs/design.md, "Arquivos do projeto"): INSERTs in db/migrations, run once per environment,
 * so rows people edit later in the app are never overwritten.
 */
final readonly class ImportSpreadsheet implements Tool
{
    private const int ROWS_PER_INSERT = 500;

    private const string IDENTIFIER = '/^[a-z][a-z0-9_]{0,62}$/';

    public function __construct(private Project $project, private ProjectWorkspace $workspace) {}

    public function name(): string
    {
        return 'import_spreadsheet';
    }

    public function description(): string
    {
        return 'Seed an app table with the rows of an uploaded spreadsheet sheet. Create the table first with its own migration; '
            .'this writes the next db/migrations/NNN_seed_<table>.sql with INSERTs, mapping sheet headers to table columns. '
            .'Empty cells become NULL. Up to '.$this->maxRows().' rows.';
    }

    public function handle(Request $request): string
    {
        $table = (string) $request['table'];

        try {
            if (preg_match(self::IDENTIFIER, $table) !== 1) {
                throw InvalidSpreadsheetImport::badTable($table);
            }

            $mapping = $this->mapping((array) ($request['columns'] ?? []));
        } catch (InvalidSpreadsheetImport $exception) {
            return 'Error: '.$exception->getMessage();
        }

        $file = app(ProjectFileByNameQuery::class)->handle($this->project, (string) $request['name']);

        if ($file === null || $file->kind !== FileKind::Spreadsheet || ! $file->status->isReady()) {
            return "Error: there is no ready spreadsheet named {$request['name']} among the uploaded files.";
        }

        try {
            $sheets = app(FileTextExtractor::class)->sheets($file->localPath(), $file->extension);
        } catch (Throwable $exception) {
            return "Error: {$file->name} could not be read: {$exception->getMessage()}";
        }

        $sheetName = trim((string) ($request['sheet'] ?? ''));
        $rows = $sheetName === '' ? (array_values($sheets)[0] ?? null) : ($sheets[$sheetName] ?? null);

        if ($rows === null) {
            return "Error: {$file->name} has no sheet \"{$sheetName}\". Sheets: ".implode(', ', array_keys($sheets)).'.';
        }

        $header = array_shift($rows) ?? [];
        $positions = [];

        foreach ($mapping as $source => $column) {
            $position = array_search($source, $header, true);

            if ($position === false) {
                return "Error: the sheet has no column \"{$source}\". Its headers: ".implode(', ', $header).'.';
            }

            $positions[$column] = $position;
        }

        if (count($rows) > $this->maxRows()) {
            return 'Error: the sheet has '.count($rows).' rows, more than '.$this->maxRows().'. Suggest asking an admin to publish this data as company data instead.';
        }

        if ($rows === []) {
            return 'Error: the sheet has no data rows.';
        }

        $path = $this->nextMigration($table);

        try {
            $this->workspace->writeFile($this->project, $path, $this->sql($table, $positions, $rows, $file->name), (int) config('promobuilder.files.max_seed_bytes'));
        } catch (WorkspaceException $exception) {
            return 'Error: '.$exception->getMessage();
        }

        return "Wrote {$path} with ".count($rows).' rows into '.$table.'. It runs once in each environment (preview on the next build, production when published).';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The uploaded spreadsheet, e.g. Metas.xlsx.')->required(),
            'sheet' => $schema->string()->description('The sheet to import; the first one when omitted.'),
            'table' => $schema->string()->description('The app table to fill, already created by a migration.')->required(),
            'columns' => $schema->array()->items($schema->object([
                'header' => $schema->string()->description('A header of the sheet, exactly as it appears.')->required(),
                'column' => $schema->string()->description('The table column that receives it.')->required(),
            ]))->description('Which sheet column goes into which table column. Do not map id, owner_id, created_at or updated_at.')->required(),
        ];
    }

    /**
     * Above this, the data belongs in the company databases, not in a migration.
     */
    private function maxRows(): int
    {
        return (int) config('promobuilder.files.max_seed_rows');
    }

    /**
     * @param  array<mixed>  $columns
     * @return array<string, string> header => column
     *
     * @throws InvalidSpreadsheetImport
     */
    private function mapping(array $columns): array
    {
        $mapping = [];

        foreach ($columns as $pair) {
            $header = trim((string) (is_array($pair) ? ($pair['header'] ?? '') : ''));
            $column = trim((string) (is_array($pair) ? ($pair['column'] ?? '') : ''));

            if ($header === '' || preg_match(self::IDENTIFIER, $column) !== 1 || in_array($column, ['id', 'owner_id', 'created_at', 'updated_at'], true)) {
                throw InvalidSpreadsheetImport::badMapping($column);
            }

            $mapping[$header] = $column;
        }

        return $mapping === [] ? throw InvalidSpreadsheetImport::emptyMapping() : $mapping;
    }

    /**
     * @param  array<string, int>  $positions  column => position in the row
     * @param  list<list<string>>  $rows
     */
    private function sql(string $table, array $positions, array $rows, string $source): string
    {
        // Quoted: a valid column may still be an SQL keyword (order, group).
        $columns = implode(', ', array_map(fn (string $column): string => "\"{$column}\"", array_keys($positions)));
        $statements = ["-- Seed of {$table} from {$source}: runs once per environment."];

        foreach (array_chunk($rows, self::ROWS_PER_INSERT) as $chunk) {
            $values = array_map(function (array $row) use ($positions): string {
                $cells = array_map(function (int $position) use ($row): string {
                    $value = $row[$position] ?? '';

                    return $value === '' ? 'NULL' : "'".str_replace("'", "''", $value)."'";
                }, array_values($positions));

                return '('.implode(', ', $cells).')';
            }, $chunk);

            $statements[] = "INSERT INTO \"{$table}\" ({$columns}) VALUES\n".implode(",\n", $values).';';
        }

        return implode("\n\n", $statements)."\n";
    }

    private function nextMigration(string $table): string
    {
        $numbers = array_map(
            fn (string $path): int => (int) basename($path),
            array_filter($this->workspace->listFiles($this->project), fn (string $path): bool => preg_match('#^db/migrations/\d+_[^/]+\.sql$#', $path) === 1),
        );

        return sprintf('db/migrations/%03d_seed_%s.sql', ($numbers === [] ? 0 : max($numbers)) + 1, $table);
    }
}
