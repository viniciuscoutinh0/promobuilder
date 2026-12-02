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
    $this->project = Project::factory()->create();
    app(ProjectWorkspace::class)->initialize($this->project);
    app(ProjectWorkspace::class)->writeFile($this->project, 'db/migrations/001_create_lojas.sql', 'CREATE TABLE lojas (...) STRICT;');

    $book = new Spreadsheet;
    $book->getActiveSheet()->setTitle('Lojas')->fromArray([['Loja', 'Meta', 'Obs'], ["D'Ávila", 1000, ''], ['Norte', 2500, 'nova']]);
    $book->createSheet()->setTitle('Vazia');
    Storage::disk('local')->makeDirectory('project-files/1');
    (new Xlsx($book))->save(Storage::disk('local')->path('project-files/1/metas.xlsx'));
    ProjectFile::factory()->for($this->project)->create([
        'name' => 'Metas.xlsx', 'extension' => 'xlsx', 'kind' => FileKind::Spreadsheet, 'path' => 'project-files/1/metas.xlsx',
    ]);
    $this->import = fn (array $arguments): string => (new ImportSpreadsheet($this->project, app(ProjectWorkspace::class)))->handle(new Request($arguments));
});

afterEach(fn () => File::deleteDirectory($this->workspaces));

it('writes the next seed migration with the mapped columns, quoting text and nulling empty cells', function (): void {
    $result = ($this->import)(['name' => 'Metas.xlsx', 'sheet' => 'Lojas', 'table' => 'lojas', 'columns' => [
        ['header' => 'Loja', 'column' => 'nome'], ['header' => 'Meta', 'column' => 'meta'], ['header' => 'Obs', 'column' => 'observacao'],
    ]]);

    $sql = app(ProjectWorkspace::class)->readFile($this->project, 'db/migrations/002_seed_lojas.sql');
    expect($result)->toContain('Wrote db/migrations/002_seed_lojas.sql with 2 rows')
        ->and($sql)->toContain('INSERT INTO lojas (nome, meta, observacao) VALUES')
        ->toContain("('D''Ávila', '1000', NULL)")
        ->toContain("('Norte', '2500', 'nova')");

    // The seed runs on a STRICT table, as the platform's migrator would.
    $db = new PDO('sqlite::memory:');
    $db->exec('CREATE TABLE lojas (id INTEGER PRIMARY KEY, nome TEXT, meta INTEGER, observacao TEXT) STRICT');
    $db->exec($sql);
    expect($db->query('SELECT nome, meta FROM lojas ORDER BY id')->fetchAll(PDO::FETCH_NUM))->toBe([["D'Ávila", 1000], ['Norte', 2500]]);
});

it('explains what is wrong instead of writing a bad migration', function (array $arguments, string $error): void {
    expect(($this->import)($arguments))->toContain($error);
    expect(app(ProjectWorkspace::class)->listFiles($this->project))->not->toContain('db/migrations/002_seed_lojas.sql');
})->with([
    'unknown file' => [['name' => 'Outra.xlsx', 'table' => 'lojas', 'columns' => [['header' => 'Loja', 'column' => 'nome']]], 'no ready spreadsheet'],
    'unknown sheet' => [['name' => 'Metas.xlsx', 'sheet' => 'Vendas', 'table' => 'lojas', 'columns' => [['header' => 'Loja', 'column' => 'nome']]], 'Sheets: Lojas, Vazia'],
    'unknown header' => [['name' => 'Metas.xlsx', 'table' => 'lojas', 'columns' => [['header' => 'Cidade', 'column' => 'cidade']]], 'Its headers: Loja, Meta, Obs'],
    'platform column' => [['name' => 'Metas.xlsx', 'table' => 'lojas', 'columns' => [['header' => 'Loja', 'column' => 'id']]], 'other than id'],
    'bad table name' => [['name' => 'Metas.xlsx', 'table' => 'Lojas; DROP', 'columns' => [['header' => 'Loja', 'column' => 'nome']]], 'not a valid table name'],
    'empty sheet' => [['name' => 'Metas.xlsx', 'sheet' => 'Vazia', 'table' => 'lojas', 'columns' => [['header' => 'Loja', 'column' => 'nome']]], 'no column "Loja"'],
]);

it('refuses a sheet above the row limit and points to company data', function (): void {
    $book = new Spreadsheet;
    $book->getActiveSheet()->fromArray([['Item'], ...array_map(fn (int $i): array => [$i], range(1, ImportSpreadsheet::MAX_ROWS + 1))]);
    (new Xlsx($book))->save(Storage::disk('local')->path('project-files/1/grande.xlsx'));
    ProjectFile::factory()->for($this->project)->create(['name' => 'Grande.xlsx', 'extension' => 'xlsx', 'kind' => FileKind::Spreadsheet, 'path' => 'project-files/1/grande.xlsx']);

    expect(($this->import)(['name' => 'Grande.xlsx', 'table' => 'itens', 'columns' => [['header' => 'Item', 'column' => 'item']]]))
        ->toContain('company data');
});
