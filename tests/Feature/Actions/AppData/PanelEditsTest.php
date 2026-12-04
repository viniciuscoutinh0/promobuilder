<?php

declare(strict_types=1);

use App\Actions\AppData\AddAppRow;
use App\Actions\AppData\DeleteAppRows;
use App\Actions\AppData\SetAppDatabaseLimit;
use App\Actions\AppData\UpdateAppRowCell;
use App\Data\AppData\AppMigrationData;
use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Exceptions\AppData\ColumnsNotEditable;
use App\Exceptions\Apps\AppRowRejected;
use App\Models\AppDataAudit;
use App\Models\Project;
use App\Models\User;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppMigrator;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->databasesPath = sys_get_temp_dir().'/promobuilder-db-'.uniqid();
    config()->set('promobuilder.app_databases.path', $this->databasesPath);
    $this->project = Project::factory()->create();

    foreach (AppEnvironment::cases() as $environment) {
        $db = app(AppDatabase::class)->connect($this->project, $environment);
        app(AppMigrator::class)->migrate($db, [AppMigrationData::fromFile('001_t.sql', 'CREATE TABLE tasks (id INTEGER PRIMARY KEY, owner_id INTEGER, title TEXT NOT NULL, points INTEGER, created_at TEXT, updated_at TEXT) STRICT;')]);
        $db->exec("INSERT INTO tasks (owner_id, title, points) VALUES (99, 'De outro usuário', 1)");
    }
});

afterEach(function (): void {
    File::deleteDirectory($this->databasesPath);
});

function tasksRow(Project $project, AppEnvironment $environment, int $id): array|false
{
    return app(AppDatabase::class)->connect($project, $environment)->query("SELECT * FROM tasks WHERE id = {$id}")->fetch();
}

it('adds a row owned by the editor, with the platform columns filled', function (): void {
    $row = app(AddAppRow::class)->handle($this->project, AppEnvironment::Preview, 'tasks', $this->project->owner, ['title' => 'Nova', 'points' => '3']);

    expect($row['title'])->toBe('Nova')
        ->and($row['points'])->toBe(3)
        ->and($row['owner_id'])->toBe($this->project->owner_id)
        ->and($row['created_at'])->not->toBeNull()
        ->and(AppDataAudit::query()->count())->toBe(0);
});

it('edits any user\'s row and audits production changes with the old and new values', function (): void {
    app(UpdateAppRowCell::class)->handle($this->project, AppEnvironment::Production, 'tasks', $this->project->owner, 1, 'title', 'Corrigido');

    $audit = AppDataAudit::query()->sole();
    expect(tasksRow($this->project, AppEnvironment::Production, 1)['title'])->toBe('Corrigido')
        ->and($audit->action)->toBe(AppDataAuditAction::Update)
        ->and($audit->user_id)->toBe($this->project->owner_id)
        ->and($audit->table_name)->toBe('tasks')
        ->and($audit->row_id)->toBe(1)
        ->and($audit->before['title'])->toBe('De outro usuário')
        ->and($audit->after['title'])->toBe('Corrigido');
});

it('treats an empty value as NULL and reports values the column refuses', function (): void {
    app(UpdateAppRowCell::class)->handle($this->project, AppEnvironment::Preview, 'tasks', $this->project->owner, 1, 'points', '');
    expect(tasksRow($this->project, AppEnvironment::Preview, 1)['points'])->toBeNull();

    expect(fn () => app(UpdateAppRowCell::class)->handle($this->project, AppEnvironment::Preview, 'tasks', $this->project->owner, 1, 'points', 'muitos'))
        ->toThrow(AppRowRejected::class);
});

it('never edits the platform columns or unknown columns', function (string $column): void {
    expect(fn () => app(UpdateAppRowCell::class)->handle($this->project, AppEnvironment::Preview, 'tasks', $this->project->owner, 1, $column, '5'))
        ->toThrow(ColumnsNotEditable::class);
})->with(['id', 'owner_id', 'created_at', 'nada']);

it('deletes rows and audits each one in production', function (): void {
    app(AddAppRow::class)->handle($this->project, AppEnvironment::Production, 'tasks', $this->project->owner, ['title' => 'Outra']);

    app(DeleteAppRows::class)->handle($this->project, AppEnvironment::Production, 'tasks', $this->project->owner, [1, 2, 999]);

    expect(tasksRow($this->project, AppEnvironment::Production, 1))->toBeFalse()
        ->and(AppDataAudit::query()->where('action', AppDataAuditAction::Delete->value)->pluck('row_id')->all())->toBe([1, 2])
        ->and(AppDataAudit::query()->where('action', AppDataAuditAction::Insert->value)->count())->toBe(1);
});

it('lets an admin raise the production size cap of one project', function (): void {
    $admin = User::factory()->admin()->create();

    app(SetAppDatabaseLimit::class)->handle($this->project, $admin, 2048);

    expect(app(AppDatabase::class)->maxMegabytes($this->project->refresh(), AppEnvironment::Production))->toBe(2048)
        ->and(app(AppDatabase::class)->maxMegabytes($this->project, AppEnvironment::Preview))->toBe((int) config('promobuilder.app_databases.max_megabytes.preview'))
        ->and(AppDataAudit::query()->sole()->after)->toBe(['max_mb' => 2048]);

    app(SetAppDatabaseLimit::class)->handle($this->project, $admin, null);
    expect(app(AppDatabase::class)->maxMegabytes($this->project->refresh(), AppEnvironment::Production))->toBe((int) config('promobuilder.app_databases.max_megabytes.production'));
});
