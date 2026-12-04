<?php

declare(strict_types=1);

use App\Actions\AppData\SnapshotAppDatabase;
use App\Data\AppData\AppMigrationData;
use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Livewire\Projects\Database;
use App\Livewire\Projects\Show;
use App\Models\AppDataAudit;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\Version;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppMigrator;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->databasesPath = sys_get_temp_dir().'/promobuilder-db-'.uniqid();
    config()->set('promobuilder.app_databases.path', $this->databasesPath);
    $this->project = Project::factory()->create();
    $migration = ['name' => '001_tasks.sql', 'sql' => "CREATE TABLE tasks (id INTEGER PRIMARY KEY, owner_id INTEGER, title TEXT, done INTEGER, created_at TEXT, updated_at TEXT) STRICT;\nCREATE INDEX tasks_done ON tasks (done);"];
    Version::factory()->for($this->project)->create(['number' => 1, 'app_migrations' => [$migration]]);

    foreach ([AppEnvironment::Preview, AppEnvironment::Production] as $environment) {
        $db = app(AppDatabase::class)->connect($this->project, $environment);
        app(AppMigrator::class)->migrate($db, [AppMigrationData::fromFile($migration['name'], $migration['sql'])]);
    }

    $preview = app(AppDatabase::class)->connect($this->project, AppEnvironment::Preview);
    foreach (range(1, 30) as $i) {
        $preview->exec("INSERT INTO tasks (owner_id, title, done) VALUES ({$i}, 'Tarefa {$i}', ".($i % 2).')');
    }
    app(AppDatabase::class)->connect($this->project, AppEnvironment::Production)->exec("INSERT INTO tasks (title, done) VALUES ('Real de produção', 0)");
});

afterEach(function (): void {
    File::deleteDirectory($this->databasesPath);
});

it('is a tab of the project page for people who can see the data', function (): void {
    $viewer = ProjectMember::factory()->viewer()->for($this->project)->create()->user;

    Livewire::actingAs($this->project->owner)->test(Show::class, ['project' => $this->project])->assertSee('Banco');
    Livewire::actingAs($viewer)->test(Show::class, ['project' => $this->project])->assertDontSee('Banco');
});

it('shows the tables, schema and a page of rows with the total', function (): void {
    Livewire::actingAs($this->project->owner)->test(Database::class, ['project' => $this->project])
        ->assertSet('table', 'tasks')
        ->assertSee('Tarefa 1')
        ->assertSee('1–25 de 30')
        ->assertDontSee('Real de produção')
        ->set('showSchema', true)
        ->assertSee('INDEX tasks_done (done)');
});

it('filters, sorts and pages', function (): void {
    Livewire::actingAs($this->project->owner)->test(Database::class, ['project' => $this->project])
        ->set('newColumn', 'done')->set('newOperator', 'eq')->set('newValue', '1')
        ->call('addFilter')
        ->assertSee('1–15 de 15')
        ->call('sortBy', 'id')
        ->assertSet('order', 'desc')
        ->assertSeeInOrder(['Tarefa 29', 'Tarefa 27'])
        ->call('removeFilter', 0)
        ->set('perPage', 25)
        ->call('nextPage')
        ->assertSee('26–30 de 30');
});

it('replaces a filter on the same column and condition instead of ignoring one of them', function (): void {
    Livewire::actingAs($this->project->owner)->test(Database::class, ['project' => $this->project])
        ->set('newColumn', 'title')->set('newOperator', 'contains')->set('newValue', 'Tarefa 1')->call('addFilter')
        ->set('newColumn', 'title')->set('newOperator', 'contains')->set('newValue', 'Tarefa 2')->call('addFilter')
        ->assertCount('filters', 1)
        ->assertSee('1–11 de 11');
});

it('stops answering when the user loses access', function (): void {
    $editor = ProjectMember::factory()->for($this->project)->create();
    $component = Livewire::actingAs($editor->user)->test(Database::class, ['project' => $this->project]);
    $editor->delete();

    $component->call('nextPage')->assertForbidden();
});

it('refuses filters on columns that do not exist', function (): void {
    Livewire::actingAs($this->project->owner)->test(Database::class, ['project' => $this->project])
        ->set('newColumn', 'secret')->set('newOperator', 'eq')->set('newValue', 'x')
        ->call('addFilter')
        ->assertHasErrors('newColumn')
        ->assertSet('filters', []);
});

it('hides and shows columns', function (): void {
    Livewire::actingAs($this->project->owner)->test(Database::class, ['project' => $this->project])
        ->call('toggleColumn', 'title')
        ->assertDontSee('Tarefa 1')
        ->call('toggleColumn', 'title')
        ->assertSee('Tarefa 1');
});

it('shows production data only to the owner and admins', function (): void {
    $editor = ProjectMember::factory()->for($this->project)->create()->user;

    Livewire::actingAs($this->project->owner)->test(Database::class, ['project' => $this->project])
        ->call('selectEnvironment', 'production')
        ->assertSee('Real de produção');

    Livewire::actingAs(User::factory()->admin()->create())->test(Database::class, ['project' => $this->project])
        ->assertSet('environment', AppEnvironment::Production)
        ->assertSee('Real de produção');

    Livewire::actingAs($editor)->test(Database::class, ['project' => $this->project])
        ->call('selectEnvironment', 'production')
        ->assertSet('environment', AppEnvironment::Preview)
        ->assertDontSee('Real de produção');
});

it('does not open for viewers', function (): void {
    $viewer = ProjectMember::factory()->viewer()->for($this->project)->create()->user;

    Livewire::actingAs($viewer)->test(Database::class, ['project' => $this->project])->assertForbidden();
});

it('exports the filtered rows as CSV', function (): void {
    Livewire::actingAs($this->project->owner)->test(Database::class, ['project' => $this->project])
        ->set('newColumn', 'title')->set('newOperator', 'eq')->set('newValue', 'Tarefa 3')
        ->call('addFilter')
        ->call('exportCsv')
        ->assertRedirectContains('/database/preview/tasks/csv?');
});

it('lets only owners and admins download the database file', function (): void {
    $editor = ProjectMember::factory()->for($this->project)->create()->user;

    Livewire::actingAs($this->project->owner)->test(Database::class, ['project' => $this->project])
        ->call('downloadDatabase')
        ->assertRedirect(route('projects.data.download', ['project' => $this->project->slug, 'environment' => 'preview']));

    Livewire::actingAs($editor)->test(Database::class, ['project' => $this->project])
        ->call('downloadDatabase')
        ->assertNoRedirect();
});

it('lets the owner reset the preview data', function (): void {
    $editor = ProjectMember::factory()->for($this->project)->create()->user;

    Livewire::actingAs($editor)->test(Database::class, ['project' => $this->project])->call('resetPreview');
    expect(app(AppDatabase::class)->connect($this->project, AppEnvironment::Preview)->query('SELECT count(*) FROM tasks')->fetchColumn())->toBe(30);

    Livewire::actingAs($this->project->owner)->test(Database::class, ['project' => $this->project])
        ->call('resetPreview')
        ->assertSee('Nenhuma linha');
});

it('explains when the app has no database yet', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Database::class, ['project' => $project])
        ->assertSee('O app ainda não tem tabelas');
});

describe('editing', function (): void {
    it('lets editors add, edit and delete preview rows', function (): void {
        $editor = ProjectMember::factory()->for($this->project)->create()->user;
        $db = app(AppDatabase::class)->connect($this->project, AppEnvironment::Preview);

        Livewire::actingAs($editor)->test(Database::class, ['project' => $this->project])
            ->set('newRow', ['title' => 'Criada no painel', 'done' => '1'])
            ->call('addRow')
            ->assertHasNoErrors()
            ->call('updateCell', 1, 'title', 'Editada')
            ->set('selected', [2, 3])
            ->call('deleteSelected');

        expect($db->query("SELECT owner_id FROM tasks WHERE title = 'Criada no painel'")->fetchColumn())->toBe($editor->id)
            ->and($db->query('SELECT title FROM tasks WHERE id = 1')->fetchColumn())->toBe('Editada')
            ->and((int) $db->query('SELECT count(*) FROM tasks WHERE id IN (2, 3)')->fetchColumn())->toBe(0)
            ->and(AppDataAudit::query()->count())->toBe(0);
    });

    it('audits the owner\'s production edits and shows them in the history', function (): void {
        Livewire::actingAs($this->project->owner)->test(Database::class, ['project' => $this->project])
            ->call('selectEnvironment', 'production')
            ->call('updateCell', 1, 'title', 'Corrigida em produção')
            ->assertSee('Editou linha');

        expect(AppDataAudit::query()->sole()->after['title'])->toBe('Corrigida em produção');
    });

    it('does not let admins edit production rows', function (): void {
        Livewire::actingAs(User::factory()->admin()->create())->test(Database::class, ['project' => $this->project])
            ->call('updateCell', 1, 'title', 'x');

        expect(app(AppDatabase::class)->connect($this->project, AppEnvironment::Production)->query('SELECT title FROM tasks WHERE id = 1')->fetchColumn())
            ->toBe('Real de produção');
    });

    it('shows the database error when a value is refused', function (): void {
        Livewire::actingAs($this->project->owner)->test(Database::class, ['project' => $this->project])
            ->set('newRow', ['title' => 'x', 'done' => 'talvez'])
            ->call('addRow')
            ->assertHasErrors('newRow');
    });

    it('records when an admin reads production data', function (): void {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(Database::class, ['project' => $this->project]);

        expect(AppDataAudit::query()->sole())
            ->action->toBe(AppDataAuditAction::View)
            ->user_id->toBe($admin->id)
            ->table_name->toBe('tasks');
    });
});

it('records admin reads while paging, at most once every 10 minutes per table', function (): void {
    $admin = User::factory()->admin()->create();
    $component = Livewire::actingAs($admin)->test(Database::class, ['project' => $this->project]);

    $component->call('sortBy', 'title')->call('nextPage');
    expect(AppDataAudit::query()->count())->toBe(1);

    $this->travel(11)->minutes();
    $component->call('sortBy', 'title');
    expect(AppDataAudit::query()->count())->toBe(2);
});

it('clears the selection when the page changes and caps deletions', function (): void {
    Livewire::actingAs($this->project->owner)->test(Database::class, ['project' => $this->project])
        ->set('selected', [1, 2])
        ->call('nextPage')
        ->assertSet('selected', [])
        ->set('selected', range(1, 101))
        ->call('deleteSelected');

    expect(app(AppDatabase::class)->connect($this->project, AppEnvironment::Preview)->query('SELECT count(*) FROM tasks')->fetchColumn())->toBe(30);
});

describe('backups and size', function (): void {
    beforeEach(function (): void {
        config()->set('promobuilder.app_databases.backups_path', $this->databasesPath.'/backups');
    });

    it('lets the owner restore a production snapshot', function (): void {
        $name = app(SnapshotAppDatabase::class)->handle($this->project);
        app(AppDatabase::class)->connect($this->project, AppEnvironment::Production)->exec('DELETE FROM tasks');

        Livewire::actingAs($this->project->owner)->test(Database::class, ['project' => $this->project])
            ->call('selectEnvironment', 'production')
            ->assertSee($name)
            ->call('restoreSnapshot', $name)
            ->assertSee('Real de produção');
    });

    it('does not let editors or admins restore backups', function (): void {
        $name = app(SnapshotAppDatabase::class)->handle($this->project);
        app(AppDatabase::class)->connect($this->project, AppEnvironment::Production)->exec('DELETE FROM tasks');

        Livewire::actingAs(User::factory()->admin()->create())->test(Database::class, ['project' => $this->project])
            ->call('restoreSnapshot', $name);

        expect(app(AppDatabase::class)->connect($this->project, AppEnvironment::Production)->query('SELECT count(*) FROM tasks')->fetchColumn())->toBe(0);
    });

    it('lets only admins change the size limit', function (): void {
        Livewire::actingAs($this->project->owner)->test(Database::class, ['project' => $this->project])
            ->set('limitMegabytes', '2000')
            ->call('saveLimit');
        expect($this->project->refresh()->app_db_max_mb)->toBeNull();

        Livewire::actingAs(User::factory()->admin()->create())->test(Database::class, ['project' => $this->project])
            ->assertSee('de 500 MB')
            ->set('limitMegabytes', '2000')
            ->call('saveLimit')
            ->assertHasNoErrors()
            ->assertSee('de 2000 MB');
        expect($this->project->refresh()->app_db_max_mb)->toBe(2000);
    });
});
