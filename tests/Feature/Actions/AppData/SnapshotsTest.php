<?php

declare(strict_types=1);

use App\Actions\AppData\RestoreAppDatabaseSnapshot;
use App\Actions\AppData\SnapshotAppDatabase;
use App\Data\AppData\AppMigrationData;
use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Exceptions\AppData\InvalidSnapshot;
use App\Exceptions\AppData\SnapshotNotFound;
use App\Models\AppDataAudit;
use App\Models\Project;
use App\Queries\AppData\AppDatabaseSnapshotsQuery;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppMigrator;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->root = sys_get_temp_dir().'/promobuilder-db-'.uniqid();
    config()->set('promobuilder.app_databases.path', $this->root.'/databases');
    config()->set('promobuilder.app_databases.backups_path', $this->root.'/backups');
    $this->project = Project::factory()->create();
    $this->db = app(AppDatabase::class)->connect($this->project, AppEnvironment::Production);
    app(AppMigrator::class)->migrate($this->db, [AppMigrationData::fromFile('001_t.sql', <<<'SQL'
        CREATE TABLE lojas (id INTEGER PRIMARY KEY, owner_id INTEGER, nome TEXT, created_at TEXT, updated_at TEXT) STRICT;
        CREATE TABLE vendas (id INTEGER PRIMARY KEY, owner_id INTEGER, loja_id INTEGER REFERENCES lojas(id), total INTEGER, created_at TEXT, updated_at TEXT) STRICT;
        CREATE INDEX vendas_loja ON vendas (loja_id);
        INSERT INTO lojas (nome) VALUES ('Centro');
        INSERT INTO vendas (loja_id, total) VALUES (1, 100);
        SQL)]);
});

afterEach(function (): void {
    File::deleteDirectory($this->root);
});

it('takes a snapshot of the production database and lists it', function (): void {
    $this->travelTo('2026-11-14 02:30:00');

    $name = app(SnapshotAppDatabase::class)->handle($this->project);

    $snapshots = app(AppDatabaseSnapshotsQuery::class)->handle($this->project);
    expect($name)->toBe('2026-11-14_023000.sqlite')
        ->and($snapshots)->toHaveCount(1)
        ->and($snapshots[0]['name'])->toBe($name)
        ->and($snapshots[0]['size'])->toBeGreaterThan(0);
});

it('restores a snapshot, keeping the state before the restore as another snapshot', function (): void {
    $this->travelTo('2026-11-13 02:30:00');
    $name = app(SnapshotAppDatabase::class)->handle($this->project);
    $this->db->exec('DELETE FROM vendas');
    $this->db->exec("INSERT INTO lojas (nome) VALUES ('Nova')");
    $this->travelTo('2026-11-14 10:00:00');

    app(RestoreAppDatabaseSnapshot::class)->handle($this->project, $this->project->owner, $name);

    $db = app(AppDatabase::class)->connect($this->project, AppEnvironment::Production);
    expect($db->query('SELECT total FROM vendas')->fetchAll(PDO::FETCH_COLUMN))->toBe([100])
        ->and($db->query('SELECT nome FROM lojas')->fetchAll(PDO::FETCH_COLUMN))->toBe(['Centro'])
        ->and($db->query("SELECT name FROM sqlite_schema WHERE type = 'index' AND name = 'vendas_loja'")->fetchColumn())->toBe('vendas_loja')
        ->and($db->query('SELECT name FROM _migrations')->fetchAll(PDO::FETCH_COLUMN))->toBe(['001_t.sql'])
        ->and(array_column(app(AppDatabaseSnapshotsQuery::class)->handle($this->project), 'name'))->toContain('2026-11-14_100000-antes-de-restaurar.sqlite')
        ->and(AppDataAudit::query()->sole()->action)->toBe(AppDataAuditAction::Restore);
});

it('keeps production as it was when the restore cannot finish', function (): void {
    // Hand-made snapshot: the first table is fine, the second has a name the platform never creates.
    $directory = $this->root."/backups/{$this->project->public_id}";
    File::ensureDirectoryExists($directory);
    $snapshot = new PDO("sqlite:{$directory}/2026-11-13_023000.sqlite");
    $snapshot->exec('CREATE TABLE lojas (id INTEGER PRIMARY KEY, owner_id INTEGER, nome TEXT, created_at TEXT, updated_at TEXT) STRICT');
    $snapshot->exec('CREATE TABLE "Ruim" (id INTEGER PRIMARY KEY)');
    $snapshot = null;

    expect(fn () => app(RestoreAppDatabaseSnapshot::class)->handle($this->project, $this->project->owner, '2026-11-13_023000.sqlite'))
        ->toThrow(InvalidSnapshot::class);

    $db = app(AppDatabase::class)->connect($this->project, AppEnvironment::Production);
    expect($db->query('SELECT nome FROM lojas')->fetchAll(PDO::FETCH_COLUMN))->toBe(['Centro'])
        ->and($db->query('SELECT total FROM vendas')->fetchAll(PDO::FETCH_COLUMN))->toBe([100])
        ->and(AppDataAudit::query()->count())->toBe(0);
});

it('refuses snapshot names that are not snapshots of this project', function (string $name): void {
    expect(fn () => app(RestoreAppDatabaseSnapshot::class)->handle($this->project, $this->project->owner, $name))
        ->toThrow(SnapshotNotFound::class);
})->with(['../databases/x/production.sqlite', '2026-01-01_000000.sqlite', 'qualquer.sqlite']);

it('keeps snapshots for a week', function (): void {
    $this->travelTo('2026-11-01 02:30:00');
    app(SnapshotAppDatabase::class)->handle($this->project);
    $this->travelTo('2026-11-14 02:30:00');

    $this->artisan('promobuilder:snapshot-app-databases')->assertSuccessful();

    expect(array_column(app(AppDatabaseSnapshotsQuery::class)->handle($this->project), 'name'))->toBe(['2026-11-14_023000.sqlite']);
});

it('skips projects without a production database', function (): void {
    $other = Project::factory()->create();

    $this->artisan('promobuilder:snapshot-app-databases')->assertSuccessful();

    expect(app(AppDatabaseSnapshotsQuery::class)->handle($other))->toBe([])
        ->and(app(AppDatabase::class)->exists($other, AppEnvironment::Production))->toBeFalse();
});
