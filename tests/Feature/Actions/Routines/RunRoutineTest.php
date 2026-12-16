<?php

declare(strict_types=1);

use App\Actions\Apps\CreateAppRow;
use App\Actions\Routines\RunRoutine;
use App\Data\AppData\AppMigrationData;
use App\Data\Emails\EmailTemplateData;
use App\Enums\AppEnvironment;
use App\Enums\EmailVariableType;
use App\Enums\RoutineRunStatus;
use App\Enums\RoutineTrigger;
use App\Exceptions\Routines\RoutineNotFound;
use App\Jobs\SendAppEmailJob;
use App\Models\DataGrant;
use App\Models\DbConnection;
use App\Models\EmailSend;
use App\Models\MailProvider;
use App\Models\MailSettings;
use App\Models\NamedQuery;
use App\Models\Project;
use App\Models\RoutineRun;
use App\Models\User;
use App\Models\Version;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppMigrator;
use App\Services\Routines\RoutineReader;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

usesTemporaryAppDatabases();

beforeEach(function (): void {
    Queue::fake([SendAppEmailJob::class]);
    Storage::fake('local');
    config()->set('promobuilder.invite_domains', ['promofarma.com.br']);
});

/**
 * A published app with a products table (two low on stock, one not) and an alerts table, and the
 * routine given frozen in the published version.
 */
function appWithRoutine(array $routine, array $tables = ['produtos' => ['access' => 'shared'], 'alertas' => ['access' => 'shared']]): Project
{
    MailSettings::current()->update(['mail_provider_id' => MailProvider::factory()->tested()->create()->id]);
    $project = Project::factory()->create(['emails_enabled_at' => now()]);

    foreach (AppEnvironment::cases() as $environment) {
        $db = app(AppDatabase::class)->connect($project, $environment);
        app(AppMigrator::class)->migrate($db, [AppMigrationData::fromFile('001_t.sql', 'CREATE TABLE produtos (id INTEGER PRIMARY KEY, owner_id INTEGER, nome TEXT NOT NULL, estoque INTEGER, alertado INTEGER, created_at TEXT, updated_at TEXT) STRICT;'
            .' CREATE TABLE alertas (id INTEGER PRIMARY KEY, owner_id INTEGER, produto TEXT, dia TEXT, created_at TEXT, updated_at TEXT) STRICT;')]);
        $db->exec("INSERT INTO produtos (owner_id, nome, estoque) VALUES (1, 'Dipirona', 3), (1, 'Dorflex', 40), (1, 'Vitamina C', 5)");
    }

    $template = new EmailTemplateData('estoque-baixo', 'Estoque baixo', ['total' => EmailVariableType::Number, 'dia' => EmailVariableType::String], '<p>{{total}} em {{dia}}</p>');
    $version = Version::factory()->for($project)->create([
        'app_config' => ['tables' => $tables, 'queries' => []],
        'email_templates' => ['estoque-baixo' => $template->toStored()],
        'routines' => ['estoque-baixo' => [
            'description' => 'Avisa compras',
            'schedule' => ['frequency' => 'daily', 'time' => '08:00', 'weekday' => null, 'monthDay' => null],
            'onlyWithRows' => true,
            ...$routine,
        ]],
    ]);
    $project->update(['published_version_id' => $version->id]);

    return $project->refresh();
}

function lowStockRoutine(array $actions): array
{
    return ['read' => ['table' => 'produtos', 'where' => ['estoque' => ['lt' => 10]]], 'actions' => $actions];
}

function runRoutine(Project $project, AppEnvironment $environment = AppEnvironment::Production, ?User $user = null): RoutineRun
{
    return app(RunRoutine::class)->handle($project, 'estoque-baixo', $environment, $user ?? $project->owner, RoutineTrigger::Schedule);
}

it('emails the rows read once, with their count and a CSV of them', function (): void {
    $this->travelTo('2026-12-15 11:00:00');
    $project = appWithRoutine(lowStockRoutine([
        ['email' => ['template' => 'estoque-baixo', 'to' => ['compras@promofarma.com.br'], 'vars' => ['total' => '{{count}}', 'dia' => 'dia {{today}}'], 'attachRows' => 'produtos.csv']],
    ]));

    $run = runRoutine($project);

    $send = EmailSend::query()->sole();
    expect($run->status)->toBe(RoutineRunStatus::Succeeded)
        ->and($run->rows)->toBe(2)
        ->and($send->recipients['to'])->toBe(['compras@promofarma.com.br'])
        ->and($send->attachments[0]['filename'])->toBe('produtos.csv')
        ->and($send->user_id)->toBe($project->owner_id)
        ->and($send->environment)->toBe(AppEnvironment::Production);
    Queue::assertPushed(SendAppEmailJob::class, fn (SendAppEmailJob $job): bool => str_contains($job->email->html, '2 em dia 2026-12-15'));

    $csv = Storage::disk('local')->get(collect(Storage::disk('local')->allFiles())->sole());
    expect($csv)->toStartWith("\u{FEFF}")
        ->and(str_getcsv(explode("\n", trim($csv, "\u{FEFF}\n"))[0]))->toContain('nome', 'estoque')
        ->and($csv)->toContain('Dipirona')->toContain('Vitamina C')->not->toContain('Dorflex');
});

it('writes a row for each row read and updates the rows read, in production only', function (): void {
    $project = appWithRoutine(lowStockRoutine([
        ['insert' => ['table' => 'alertas', 'values' => ['produto' => '{{row.nome}}', 'dia' => '{{today}}']]],
        ['update' => ['table' => 'produtos', 'values' => ['alertado' => 1]]],
    ]));

    runRoutine($project);

    $production = app(AppDatabase::class)->connect($project, AppEnvironment::Production);
    $preview = app(AppDatabase::class)->connect($project, AppEnvironment::Preview);
    expect($production->query('SELECT produto FROM alertas ORDER BY id')->fetchAll(PDO::FETCH_COLUMN))->toBe(['Dipirona', 'Vitamina C'])
        ->and($production->query('SELECT nome FROM produtos WHERE alertado = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN))->toBe(['Dipirona', 'Vitamina C'])
        ->and($preview->query('SELECT count(*) FROM alertas')->fetchColumn())->toBe(0);
});

it('skips the actions when the read found no rows', function (): void {
    $project = appWithRoutine(['read' => ['table' => 'produtos', 'where' => ['estoque' => ['lt' => 0]]], 'actions' => [
        ['email' => ['template' => 'estoque-baixo', 'to' => ['compras@promofarma.com.br'], 'vars' => ['total' => 0, 'dia' => 'x']]],
    ]]);

    $run = runRoutine($project);

    expect($run->status)->toBe(RoutineRunStatus::Skipped)
        ->and($run->rows)->toBe(0)
        ->and(EmailSend::query()->count())->toBe(0);
});

it('runs the actions without rows when the routine runs always, without an empty CSV', function (): void {
    $project = appWithRoutine(['onlyWithRows' => false, 'read' => ['table' => 'produtos', 'where' => ['estoque' => ['lt' => 0]]], 'actions' => [
        ['email' => ['template' => 'estoque-baixo', 'to' => ['compras@promofarma.com.br'], 'vars' => ['total' => '{{count}}', 'dia' => '{{today}}'], 'attachRows' => 'produtos.csv']],
    ]]);

    expect(runRoutine($project)->status)->toBe(RoutineRunStatus::Succeeded)
        ->and(EmailSend::query()->sole()->attachments)->toBeNull();
});

it('records an unexpected error as a failed run', function (): void {
    $project = appWithRoutine(lowStockRoutine([['insert' => ['table' => 'alertas', 'values' => ['produto' => '{{row.nome}}']]]]));
    $this->mock(CreateAppRow::class)->shouldReceive('handle')->andThrow(new ErrorException('Array to string conversion'));

    $run = runRoutine($project);

    expect($run->status)->toBe(RoutineRunStatus::Failed)
        ->and($run->error)->toContain('unexpected error')
        ->and($run->exists)->toBeTrue();
});

it('reads a company query the project has got', function (): void {
    $project = appWithRoutine(['read' => ['companyQuery' => 'vendas_por_loja', 'params' => ['loja' => 1]], 'actions' => [
        ['email' => ['template' => 'estoque-baixo', 'to' => ['compras@promofarma.com.br'], 'vars' => ['total' => '{{count}}', 'dia' => '{{today}}'], 'attachRows' => 'vendas.csv']],
    ]]);
    $query = NamedQuery::factory()->for(DbConnection::factory()->sqlite(houseSqlite())->create(), 'connection')->create([
        'name' => 'vendas_por_loja',
        'sql' => 'select dia, total from vendas where loja = :loja',
        'parameters' => [['name' => 'loja', 'type' => 'integer', 'required' => true]],
    ]);
    DataGrant::factory()->approved()->for($project->owner)->for($query, 'grantable')->create();

    $run = runRoutine($project);

    expect($run->error)->toBeNull()->and($run->status)->toBe(RoutineRunStatus::Succeeded)->and($run->rows)->toBe(2);
});

it('fails the run with the reason when it cannot finish', function (array $routine, string $reason): void {
    $project = appWithRoutine($routine);

    $run = runRoutine($project);

    expect($run->status)->toBe(RoutineRunStatus::Failed)
        ->and($run->error)->toContain($reason);
})->with([
    'company data not granted' => [['read' => ['companyQuery' => 'vendas_por_loja'], 'actions' => [['email' => ['template' => 'estoque-baixo', 'to' => ['a@promofarma.com.br'], 'vars' => ['total' => 0, 'dia' => 'x']]]]], 'vendas_por_loja'],
    'unknown column in the filter' => [['read' => ['table' => 'produtos', 'where' => ['preco' => 1]], 'actions' => [['email' => ['template' => 'estoque-baixo', 'to' => ['a@promofarma.com.br'], 'vars' => ['total' => 0, 'dia' => 'x']]]]], 'preco'],
    'unknown column to write' => [lowStockRoutine([['insert' => ['table' => 'alertas', 'values' => ['loja' => 1]]]]), 'loja'],
    'row column the read does not have' => [lowStockRoutine([['insert' => ['table' => 'alertas', 'values' => ['produto' => '{{row.marca}}']]]]), 'marca'],
    'recipient outside the company' => [lowStockRoutine([['email' => ['template' => 'estoque-baixo', 'to' => ['fulano@gmail.com'], 'vars' => ['total' => 0, 'dia' => 'x']]]]), 'fulano@gmail.com'],
]);

it('fails instead of cutting the rows when the read finds more than it may', function (): void {
    $project = appWithRoutine(lowStockRoutine([['update' => ['table' => 'produtos', 'values' => ['alertado' => 1]]]]));
    RoutineReader::$maxRows = 1;

    $run = runRoutine($project);

    expect($run->status)->toBe(RoutineRunStatus::Failed)
        ->and($run->error)->toContain('more than 1 rows')
        ->and(app(AppDatabase::class)->connect($project, AppEnvironment::Production)->query('SELECT count(*) FROM produtos WHERE alertado = 1')->fetchColumn())->toBe(0);
})->after(fn () => RoutineReader::$maxRows = RoutineReader::MAX_ROWS);

it('refuses a company query parameter of the wrong type with its name', function (): void {
    $project = appWithRoutine(['read' => ['companyQuery' => 'vendas_por_loja', 'params' => ['loja' => 'doze']], 'actions' => [
        ['email' => ['template' => 'estoque-baixo', 'to' => ['compras@promofarma.com.br'], 'vars' => ['total' => 0, 'dia' => 'x']]],
    ]]);
    $query = NamedQuery::factory()->for(DbConnection::factory()->sqlite(houseSqlite())->create(), 'connection')->create([
        'name' => 'vendas_por_loja',
        'sql' => 'select dia, total from vendas where loja = :loja',
        'parameters' => [['name' => 'loja', 'type' => 'integer', 'required' => true]],
    ]);
    DataGrant::factory()->approved()->for($project->owner)->for($query, 'grantable')->create();

    $run = runRoutine($project);

    expect($run->status)->toBe(RoutineRunStatus::Failed)->and($run->error)->toContain('"loja"');
});

it('sends past the per-minute limit of a person, which is for clicks, not for routines', function (): void {
    $project = appWithRoutine(lowStockRoutine([
        ['email' => ['template' => 'estoque-baixo', 'to' => ['compras@promofarma.com.br'], 'vars' => ['total' => '{{count}}', 'dia' => '{{today}}']]],
    ]));
    MailSettings::current()->update(['per_minute_limit' => 1]);

    expect(runRoutine($project)->status)->toBe(RoutineRunStatus::Succeeded)
        ->and(runRoutine($project)->status)->toBe(RoutineRunStatus::Succeeded);
});

it('runs on the latest build of the preview as whoever runs it, sending only to them', function (): void {
    $project = appWithRoutine(lowStockRoutine([
        ['email' => ['template' => 'estoque-baixo', 'to' => ['compras@promofarma.com.br'], 'vars' => ['total' => '{{count}}', 'dia' => '{{today}}']]],
        ['insert' => ['table' => 'alertas', 'values' => ['produto' => '{{row.nome}}']]],
    ]));
    $editor = User::factory()->create();

    $run = runRoutine($project, AppEnvironment::Preview, $editor);

    expect($run->status)->toBe(RoutineRunStatus::Succeeded)
        ->and($run->user_id)->toBe($editor->id)
        ->and(EmailSend::query()->sole())->environment->toBe(AppEnvironment::Preview)->user_id->toBe($editor->id)
        ->and(app(AppDatabase::class)->connect($project, AppEnvironment::Preview)->query('SELECT count(*) FROM alertas')->fetchColumn())->toBe(2)
        ->and(app(AppDatabase::class)->connect($project, AppEnvironment::Production)->query('SELECT count(*) FROM alertas')->fetchColumn())->toBe(0);
});

it('refuses a routine the served version does not have', function (): void {
    $project = appWithRoutine(lowStockRoutine([]));

    expect(fn () => app(RunRoutine::class)->handle($project, 'outra', AppEnvironment::Production, $project->owner, RoutineTrigger::Schedule))
        ->toThrow(RoutineNotFound::class);
});
