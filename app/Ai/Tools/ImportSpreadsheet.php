<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\MapsToolErrors;
use App\Data\AppData\AppMigrationData;
use App\Enums\FileKind;
use App\Exceptions\Agent\ToolFailed;
use App\Exceptions\Files\UnreadableFile;
use App\Models\Project;
use App\Queries\Files\ProjectFileByNameQuery;
use App\Services\AppData\AppSchemaRules;
use App\Services\Files\FileTextExtractor;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use PhpOffice\PhpSpreadsheet\Exception as SpreadsheetException;

/**
 * Turns a sheet of an uploaded spreadsheet into a seed migration of the app's database
 * (docs/design.md, "Arquivos do projeto"): INSERTs in db/migrations, run once per environment,
 * so rows people edit later in the app are never overwritten.
 */
final readonly class ImportSpreadsheet implements AgentTool
{
    use MapsToolErrors;

    public const string NAME = 'import_spreadsheet';

    private const int ROWS_PER_INSERT = 500;

    public function __construct(private Project $project, private ProjectWorkspace $workspace) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function activityLabel(array $arguments): string
    {
        return self::READING_FILES;
    }

    public function description(): string
    {
        return 'Seed an app table with the rows of an uploaded spreadsheet sheet. Create the table first with its own migration; '
            .'this writes the next '.AppMigrationData::DIRECTORY.'/NNN_seed_<table>.sql with INSERTs, mapping sheet headers to table columns. '
            .'Empty cells become NULL. Up to '.$this->maxRows().' rows.';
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
            ]))->description('Which sheet column goes into which table column. Do not map '.$this->systemColumns().'.')->required(),
        ];
    }

    private function run(Request $request): string
    {
        $table = (string) $request['table'];

        if (! AppSchemaRules::isValidName($table)) {
            throw ToolFailed::because("{$table} is not a valid table name (lowercase letters, digits and _).");
        }

        $mapping = $this->mapping((array) ($request['columns'] ?? []));
        $file = app(ProjectFileByNameQuery::class)->handle($this->project, (string) $request['name']);

        if ($file === null || $file->kind !== FileKind::Spreadsheet || ! $file->status->isReady()) {
            throw ToolFailed::because("there is no ready spreadsheet named {$request['name']} among the uploaded files.");
        }

        try {
            $sheets = app(FileTextExtractor::class)->sheets($file->local_path, $file->type());
        } catch (UnreadableFile|SpreadsheetException $exception) {
            throw ToolFailed::because("{$file->name} could not be read: {$exception->getMessage()}");
        }

        $sheetName = trim((string) ($request['sheet'] ?? ''));
        $rows = $sheetName === '' ? (array_values($sheets)[0] ?? null) : ($sheets[$sheetName] ?? null);

        if ($rows === null) {
            throw ToolFailed::because("{$file->name} has no sheet \"{$sheetName}\". Sheets: ".implode(', ', array_keys($sheets)).'.');
        }

        $header = array_shift($rows) ?? [];
        $positions = [];

        foreach ($mapping as $source => $column) {
            $position = array_search($source, $header, true);

            if ($position === false) {
                throw ToolFailed::because("the sheet has no column \"{$source}\". Its headers: ".implode(', ', $header).'.');
            }

            $positions[$column] = $position;
        }

        if (count($rows) > $this->maxRows()) {
            throw ToolFailed::because('the sheet has '.count($rows).' rows, more than '.$this->maxRows().'. Suggest asking an admin to publish this data as company data instead.');
        }

        if ($rows === []) {
            throw ToolFailed::because('the sheet has no data rows.');
        }

        $path = AppMigrationData::nextPath($this->workspace->listFiles($this->project), "seed_{$table}");
        $this->workspace->writeFile($this->project, $path, $this->sql($table, $positions, $rows, $file->name), (int) config('promobuilder.files.max_seed_bytes'));

        return "Wrote {$path} with ".count($rows).' rows into '.$table.'. It runs once in each environment (preview on the next build, production when published).';
    }

    /**
     * Above this, the data belongs in the company databases, not in a migration.
     */
    private function maxRows(): int
    {
        return (int) config('promobuilder.files.max_seed_rows');
    }

    private function systemColumns(): string
    {
        return implode(', ', array_keys(AppSchemaRules::SYSTEM_COLUMNS));
    }

    /**
     * @param  array<mixed>  $columns
     * @return array<string, string> header => column
     */
    private function mapping(array $columns): array
    {
        $mapping = [];

        foreach ($columns as $pair) {
            $header = trim((string) (is_array($pair) ? ($pair['header'] ?? '') : ''));
            $column = trim((string) (is_array($pair) ? ($pair['column'] ?? '') : ''));

            if ($header === '' || ! AppSchemaRules::isValidName($column) || AppSchemaRules::isSystemColumn($column)) {
                throw ToolFailed::because("map each header to a valid column name other than {$this->systemColumns()} (got \"{$column}\").");
            }

            $mapping[$header] = $column;
        }

        return $mapping === [] ? throw ToolFailed::because('map at least one sheet header to a table column.') : $mapping;
    }

    /**
     * @param  array<string, int>  $positions  column => position in the row
     * @param  list<list<string>>  $rows
     */
    private function sql(string $table, array $positions, array $rows, string $source): string
    {
        // Quoted: a valid column may still be an SQL keyword (order, group).
        $columns = implode(', ', array_map(AppSchemaRules::quote(...), array_keys($positions)));
        $statements = ["-- Seed of {$table} from {$source}: runs once per environment."];

        foreach (array_chunk($rows, self::ROWS_PER_INSERT) as $chunk) {
            $values = array_map(function (array $row) use ($positions): string {
                $cells = array_map(function (int $position) use ($row): string {
                    $value = $row[$position] ?? '';

                    return $value === '' ? 'NULL' : "'".str_replace("'", "''", $value)."'";
                }, array_values($positions));

                return '('.implode(', ', $cells).')';
            }, $chunk);

            $statements[] = 'INSERT INTO '.AppSchemaRules::quote($table)." ({$columns}) VALUES\n".implode(",\n", $values).';';
        }

        return implode("\n\n", $statements)."\n";
    }
}
