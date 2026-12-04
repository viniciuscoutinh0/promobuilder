<?php

declare(strict_types=1);

use App\Ai\Tools\ImportSpreadsheet;
use App\Enums\FileKind;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Tools\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function (): void {
    config()->set('promobuilder.workspaces_path', $this->workspaces = sys_get_temp_dir().'/promobuilder-tests-'.uniqid());
    Storage::fake('local');
});

afterEach(fn () => File::deleteDirectory($this->workspaces));

/**
 * A project with a lojas table migration and an uploaded Metas.xlsx (sheets Lojas and Vazia).
 *
 * @param  list<list<mixed>>  $rows
 */
function projectWithSheet(array $rows = [['Loja', 'Meta', 'Obs'], ["D'Ávila", 1000, ''], ['Norte', 2500, 'nova']]): Project
{
    $project = Project::factory()->create();
    app(ProjectWorkspace::class)->initialize($project);
    app(ProjectWorkspace::class)->writeFile($project, 'db/migrations/001_create_lojas.sql', 'CREATE TABLE lojas (...) STRICT;');

    $book = new Spreadsheet;
    $book->getActiveSheet()->setTitle('Lojas')->fromArray($rows);
    $book->createSheet()->setTitle('Vazia');
    Storage::disk('local')->makeDirectory('project-files/1');
    (new Xlsx($book))->save(Storage::disk('local')->path('project-files/1/metas.xlsx'));
    ProjectFile::factory()->for($project)->create([
        'name' => 'Metas.xlsx', 'extension' => 'xlsx', 'kind' => FileKind::Spreadsheet, 'path' => 'project-files/1/metas.xlsx',
    ]);

    return $project;
}

function importSheet(Project $project, array $arguments): string
{
    return (new ImportSpreadsheet($project, app(ProjectWorkspace::class)))->handle(new Request($arguments));
}

it('writes the next seed migration with the mapped columns, quoting names and text and nulling empty cells', function (): void {
    $project = projectWithSheet();

    $result = importSheet($project, ['name' => 'Metas.xlsx', 'sheet' => 'Lojas', 'table' => 'lojas', 'columns' => [
        ['header' => 'Loja', 'column' => 'nome'], ['header' => 'Meta', 'column' => 'meta'], ['header' => 'Obs', 'column' => 'order'],
    ]]);

    $sql = app(ProjectWorkspace::class)->readFile($project, 'db/migrations/002_seed_lojas.sql');
    expect($result)->toContain('Wrote db/migrations/002_seed_lojas.sql with 2 rows')
        ->and($sql)->toContain('INSERT INTO "lojas" ("nome", "meta", "order") VALUES')
        ->toContain("('D''Ávila', '1000', NULL)")
        ->toContain("('Norte', '2500', 'nova')");

    // The seed runs on a STRICT table, as the platform's migrator would, even with a keyword column.
    $db = new PDO('sqlite::memory:');
    $db->exec('CREATE TABLE lojas (id INTEGER PRIMARY KEY, nome TEXT, meta INTEGER, "order" TEXT) STRICT');
    $db->exec($sql);
    expect($db->query('SELECT nome, meta FROM lojas ORDER BY id')->fetchAll(PDO::FETCH_NUM))->toBe([["D'Ávila", 1000], ['Norte', 2500]]);
});

it('writes a seed larger than the code file limit', function (): void {
    config()->set('promobuilder.max_file_bytes', 1_000);
    $project = projectWithSheet([['Loja'], ...array_map(fn (int $i): array => ["Loja número {$i}"], range(1, 200))]);

    expect(importSheet($project, ['name' => 'Metas.xlsx', 'table' => 'lojas', 'columns' => [['header' => 'Loja', 'column' => 'nome']]]))
        ->toContain('with 200 rows');
});

it('explains what is wrong instead of writing a bad migration', function (array $arguments, string $error): void {
    $project = projectWithSheet();

    expect(importSheet($project, $arguments))->toContain($error);
    expect(app(ProjectWorkspace::class)->listFiles($project))->not->toContain('db/migrations/002_seed_lojas.sql');
})->with([
    'unknown file' => [['name' => 'Outra.xlsx', 'table' => 'lojas', 'columns' => [['header' => 'Loja', 'column' => 'nome']]], 'no ready spreadsheet'],
    'unknown sheet' => [['name' => 'Metas.xlsx', 'sheet' => 'Vendas', 'table' => 'lojas', 'columns' => [['header' => 'Loja', 'column' => 'nome']]], 'Sheets: Lojas, Vazia'],
    'unknown header' => [['name' => 'Metas.xlsx', 'table' => 'lojas', 'columns' => [['header' => 'Cidade', 'column' => 'cidade']]], 'Its headers: Loja, Meta, Obs'],
    'platform column' => [['name' => 'Metas.xlsx', 'table' => 'lojas', 'columns' => [['header' => 'Loja', 'column' => 'id']]], 'other than id'],
    'no mapping' => [['name' => 'Metas.xlsx', 'table' => 'lojas', 'columns' => []], 'at least one sheet header'],
    'bad table name' => [['name' => 'Metas.xlsx', 'table' => 'Lojas; DROP', 'columns' => [['header' => 'Loja', 'column' => 'nome']]], 'not a valid table name'],
    'table name with a trailing newline' => [['name' => 'Metas.xlsx', 'table' => "lojas\n", 'columns' => [['header' => 'Loja', 'column' => 'nome']]], 'not a valid table name'],
    'empty sheet' => [['name' => 'Metas.xlsx', 'sheet' => 'Vazia', 'table' => 'lojas', 'columns' => [['header' => 'Loja', 'column' => 'nome']]], 'no column "Loja"'],
]);

it('refuses a sheet above the row limit and points to company data', function (): void {
    config()->set('promobuilder.files.max_seed_rows', 1);

    expect(importSheet(projectWithSheet(), ['name' => 'Metas.xlsx', 'table' => 'lojas', 'columns' => [['header' => 'Loja', 'column' => 'nome']]]))
        ->toContain('the sheet has 2 rows, more than 1')
        ->toContain('company data');
});
