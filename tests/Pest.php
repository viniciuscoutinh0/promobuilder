<?php

use App\Actions\Auth\ExchangeHostCode;
use App\Actions\Auth\IssueHostCode;
use App\Actions\Versions\RecordVersion;
use App\Data\AppData\AppMigrationData;
use App\Enums\AppEnvironment;
use App\Enums\HostKind;
use App\Enums\VersionSource;
use App\Jobs\CaptureProjectThumbnailJob;
use App\Models\AiSettings;
use App\Models\MailProvider;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppMigrator;
use App\Services\Mail\ProviderMailer;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Contracts\Mail\Mailer as MailerContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\MailManager;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)
    // Every successful build asks the exporter for a photo; on the sync queue that would leave the test.
    ->beforeEach(fn () => Queue::fake([CaptureProjectThumbnailJob::class]))
    ->afterEach(function (): void {
        foreach ($GLOBALS['temporaryFiles'] ?? [] as $path) {
            is_dir($path) ? File::deleteDirectory($path) : File::delete($path);
        }

        $GLOBALS['temporaryFiles'] = [];
    })
    ->in('Feature');

/**
 * Sends the apps' emails to an array transport instead of the provider; with a failure, every send throws it.
 */
function fakeProviderMailer(?Throwable $failure = null): ArrayTransport
{
    $transport = new ArrayTransport;
    app()->instance(ProviderMailer::class, new class(app(MailManager::class), $transport, $failure) extends ProviderMailer
    {
        public function __construct(MailManager $mail, private ArrayTransport $transport, private ?Throwable $failure)
        {
            parent::__construct($mail);
        }

        public function mailer(MailProvider $provider): MailerContract
        {
            if ($this->failure !== null) {
                throw $this->failure;
            }

            $mailer = new Mailer('fake', app('view'), $this->transport, app('events'));
            $mailer->alwaysFrom($provider->from_address);

            return $mailer;
        }
    });

    return $transport;
}

/**
 * A new empty file in the system temp folder, deleted after the test.
 */
function temporaryFile(string $prefix): string
{
    $path = (string) tempnam(sys_get_temp_dir(), $prefix);
    $GLOBALS['temporaryFiles'][] = $path;

    return $path;
}

/**
 * A new empty folder in the system temp folder, deleted with its contents after the test.
 */
function temporaryDirectory(string $prefix): string
{
    $path = sys_get_temp_dir().'/'.uniqid($prefix, true);
    File::ensureDirectoryExists($path);
    $GLOBALS['temporaryFiles'][] = $path;

    return $path;
}

/**
 * Gives every test of the calling file its own empty workspaces folder, deleted after the test.
 */
function usesTemporaryWorkspaces(): void
{
    beforeEach(function (): void {
        $this->workspacesPath = sys_get_temp_dir().'/promobuilder-tests-'.uniqid('', true);
        config()->set('promobuilder.workspaces_path', $this->workspacesPath);
    });

    afterEach(function (): void {
        File::deleteDirectory($this->workspacesPath);
    });
}

/**
 * A project whose repository holds the template, recorded as its first version. Fake the build
 * queue first: recording a version queues its build.
 */
function projectFromTemplate(): Project
{
    $project = Project::factory()->create();
    app(RecordVersion::class)->handle($project, app(ProjectWorkspace::class)->initialize($project), VersionSource::Template);

    return $project->refresh();
}

/**
 * A SQLite file standing in for a house SQL Server database: products and sales tables.
 */
function houseSqlite(): string
{
    $path = temporaryFile('house-');
    $pdo = new PDO('sqlite:'.$path);
    $pdo->exec('create table produtos (id integer primary key, nome text, preco numeric, ativo integer, custo numeric)');
    $pdo->exec('create view produtos_ativos as select id, nome from produtos where ativo = 1');
    $pdo->exec('create table vendas (id integer primary key, loja integer, total numeric, dia text)');
    $pdo->exec("insert into produtos (id, nome, preco, ativo, custo) values (1, 'Dipirona', 9.9, 1, 3), (2, 'Vitamina C', 25.5, 1, 10), (3, 'Protetor', 59.9, 0, 30), (4, 'Dorflex', 14.5, 1, 5)");
    $pdo->exec("insert into vendas (loja, total, dia) values (1, 100, '2026-11-01'), (1, 50, '2026-11-02'), (2, 70, '2026-11-01')");

    return $path;
}

/**
 * Session for $user on a host of $project, as the browser would hold it after /__pb/auth.
 */
function hostSession(HostKind $host, Project $project, ?User $user = null): string
{
    $code = app(IssueHostCode::class)->handle($host, $project, $user ?? $project->owner);

    return app(ExchangeHostCode::class)->handle($host, $project, $code)->token;
}

function previewToken(Project $project, ?User $user = null): string
{
    return hostSession(HostKind::Preview, $project, $user);
}

function apiUrl(Project $project, string $path): string
{
    return "http://{$project->public_id}.preview.test/_api{$path}";
}

/**
 * Request builder acting as the app's own page, signed in through the preview.
 */
function asApp(Project $project, ?User $user = null): TestCase
{
    return test()->withCredentials()->withUnencryptedCookie('pb_preview', previewToken($project, $user))
        ->withHeaders(['X-PromoBuilder' => '1', 'Accept' => 'application/json']);
}

/**
 * Gives every test of the calling file its own empty folders of app databases ($this->databasesPath)
 * and of their snapshots ($this->backupsPath), deleted after the test.
 */
function usesTemporaryAppDatabases(): void
{
    beforeEach(function (): void {
        $this->appDataRoot = sys_get_temp_dir().'/promobuilder-db-'.uniqid('', true);
        $this->databasesPath = "{$this->appDataRoot}/databases";
        $this->backupsPath = "{$this->appDataRoot}/backups";
        config()->set('promobuilder.app_databases.path', $this->databasesPath);
        config()->set('promobuilder.app_databases.backups_path', $this->backupsPath);
    });

    afterEach(function (): void {
        File::deleteDirectory($this->appDataRoot);
    });
}

/**
 * A project whose preview and production databases hold a tasks table, each with one row of
 * another user (id 1). Call usesTemporaryAppDatabases() in the file.
 */
function projectWithTasks(): Project
{
    $project = Project::factory()->create();

    foreach (AppEnvironment::cases() as $environment) {
        $db = app(AppDatabase::class)->connect($project, $environment);
        app(AppMigrator::class)->migrate($db, [AppMigrationData::fromFile('001_t.sql', 'CREATE TABLE tasks (id INTEGER PRIMARY KEY, owner_id INTEGER, title TEXT NOT NULL, points INTEGER, created_at TEXT, updated_at TEXT) STRICT;')]);
        $db->exec("INSERT INTO tasks (owner_id, title, points) VALUES (99, 'De outro usuário', 1)");
    }

    return $project;
}

/**
 * @return array<string, mixed>|false
 */
function tasksRow(Project $project, AppEnvironment $environment, int $id): array|false
{
    return app(AppDatabase::class)->connect($project, $environment)->query("SELECT * FROM tasks WHERE id = {$id}")->fetch();
}

/**
 * Gives every test of the calling file a configured code model (ADR 0009), so the agent can run on a fake.
 */
function usesConfiguredAi(): void
{
    beforeEach(function (): void {
        $this->aiSettings = AiSettings::factory()->create();
    });
}

/**
 * A project whose published version has a routine "estoque-baixo" every day at 08:00 in Brasília.
 */
function publishedWithRoutine(string $time = '08:00'): Project
{
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->create(['routines' => ['estoque-baixo' => [
        'description' => '',
        'schedule' => ['frequency' => 'daily', 'time' => $time, 'weekday' => null, 'monthDay' => null],
        'read' => ['table' => 'produtos', 'where' => []],
        'onlyWithRows' => true,
        'actions' => [],
    ]]]);
    $project->update(['published_version_id' => $version->id]);

    return $project->refresh();
}
