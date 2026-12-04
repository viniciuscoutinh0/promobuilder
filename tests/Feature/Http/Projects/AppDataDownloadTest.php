<?php

declare(strict_types=1);

use App\Data\AppData\AppMigrationData;
use App\Data\AppData\AppRowFilterData;
use App\Enums\AppEnvironment;
use App\Models\AppDataAudit;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppMigrator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;

beforeEach(function (): void {
    $this->databasesPath = sys_get_temp_dir().'/promobuilder-db-'.uniqid();
    config()->set('promobuilder.app_databases.path', $this->databasesPath);
    $this->project = Project::factory()->create();

    foreach (AppEnvironment::cases() as $environment) {
        $db = app(AppDatabase::class)->connect($this->project, $environment);
        app(AppMigrator::class)->migrate($db, [AppMigrationData::fromFile('001_t.sql', 'CREATE TABLE tasks (id INTEGER PRIMARY KEY, owner_id INTEGER, title TEXT, created_at TEXT, updated_at TEXT) STRICT;')]);
        $db->exec("INSERT INTO tasks (title) VALUES ('{$environment->value} A'), ('{$environment->value} B')");
    }
});

afterEach(function (): void {
    File::deleteDirectory($this->databasesPath);
    // Sent files delete themselves after sending; test responses are never sent.
    File::cleanDirectory(storage_path('app/private/database-downloads'));
});

function csvUrl(Project $project, string $environment, array $query = []): string
{
    return URL::temporarySignedRoute('projects.data.csv', now()->addMinutes(5), [
        'project' => $project->slug, 'environment' => $environment, 'table' => 'tasks', ...(new AppRowFilterData(select: ['id', 'title']))->toQuery(), ...$query,
    ]);
}

it('streams the filtered rows as CSV', function (): void {
    $response = $this->actingAs($this->project->owner)
        ->get(csvUrl($this->project, 'preview', ['where' => json_encode(['title' => 'preview B'])]))
        ->assertOk()
        ->assertDownload('tasks-preview.csv');

    expect($response->streamedContent())->toBe("id,title\n2,\"preview B\"\n");
});

it('accepts its signed link behind the TLS-terminating proxy', function (): void {
    // Production: the browser gets an https link, the proxy forwards plain http with X-Forwarded-Proto.
    URL::forceScheme('https');
    $url = csvUrl($this->project, 'preview');
    URL::forceScheme(null);

    $this->actingAs($this->project->owner)
        ->withHeader('X-Forwarded-Proto', 'https')
        ->get(str_replace('https://', 'http://', $url))
        ->assertOk();
});

it('keeps cells that look like formulas as text', function (): void {
    app(AppDatabase::class)->connect($this->project, AppEnvironment::Preview)->exec("INSERT INTO tasks (title) VALUES ('=HYPERLINK(\"x\")')");

    $content = $this->actingAs($this->project->owner)
        ->get(csvUrl($this->project, 'preview', ['where' => json_encode(['id' => 3])]))
        ->streamedContent();

    expect($content)->toBe("id,title\n3,\"'=HYPERLINK(\"\"x\"\")\"\n");
});

it('refuses CSV links with a malformed filter', function (string $where): void {
    $this->actingAs($this->project->owner)->get(csvUrl($this->project, 'preview', ['where' => $where]))->assertNotFound();
})->with([
    'not JSON' => ['{title'],
    'not an object' => ['5'],
    'unknown operator' => [json_encode(['title' => ['between' => 1]])],
    'column the table no longer has' => [json_encode(['nada' => 1])],
]);

it('refuses CSV links with columns the table no longer has', function (array $query): void {
    $this->actingAs($this->project->owner)->get(csvUrl($this->project, 'preview', $query))->assertNotFound();
})->with([
    'in select' => [['select' => 'id,nada']],
    'in orderBy' => [['orderBy' => 'nada']],
]);

it('lets admins download and export production data, recording each copy', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('projects.data.download', ['project' => $this->project->slug, 'environment' => 'production']))->assertOk();
    $this->actingAs($admin)->get(csvUrl($this->project, 'production'))->assertOk();
    $this->actingAs($this->project->owner)->get(csvUrl($this->project, 'production'))->assertOk();

    expect(AppDataAudit::query()->orderBy('id')->pluck('action')->map->value->all())->toBe(['download', 'export']);
});

it('refuses CSV links that were changed or that the user may not open', function (): void {
    $editor = ProjectMember::factory()->for($this->project)->create()->user;

    $this->actingAs($this->project->owner)->get(csvUrl($this->project, 'preview').'&where=%7B%7D')->assertForbidden();
    $this->actingAs($editor)->get(csvUrl($this->project, 'production'))->assertForbidden();
});

it('downloads a copy of the database file for owners only', function (): void {
    $editor = ProjectMember::factory()->for($this->project)->create()->user;
    $url = route('projects.data.download', ['project' => $this->project->slug, 'environment' => 'production']);

    $this->actingAs($this->project->owner)->get($url)->assertOk()->assertDownload("{$this->project->slug}-production.sqlite");
    $this->actingAs($editor)->get(route('projects.data.download', ['project' => $this->project->slug, 'environment' => 'preview']))->assertForbidden();
});
