<?php

declare(strict_types=1);

use App\Data\AppData\AppMigrationData;
use App\Enums\AppEnvironment;
use App\Enums\ProjectRole;
use App\Models\AppRoleAssignment;
use App\Models\Group;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\Version;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppMigrator;

usesTemporaryAppDatabases();

/**
 * An app of licence requests: each person files their own, and the "aprovador" role (IT) reads them
 * all and alone writes the decision (ADR 0013).
 *
 * @return array{0: Project, 1: User, 2: User} the project, a requester and an approver
 */
function licenceRequestsApp(): array
{
    $project = Project::factory()->create();
    Version::factory()->for($project)->create(['number' => 1, 'app_config' => [
        'roles' => ['aprovador' => 'TI'],
        'tables' => [
            'solicitacoes' => ['access' => 'per-user', 'managedBy' => ['aprovador'], 'managerColumns' => ['status', 'parecer']],
            'notas' => ['access' => 'per-user'],
        ],
        'queries' => ['todas' => ['sql' => 'SELECT id, titulo FROM solicitacoes ORDER BY id', 'params' => []]],
    ]]);
    $db = app(AppDatabase::class)->connect($project, AppEnvironment::Preview);
    app(AppMigrator::class)->migrate($db, [AppMigrationData::fromFile('001_solicitacoes.sql', <<<'SQL'
        CREATE TABLE solicitacoes (id INTEGER PRIMARY KEY, owner_id INTEGER, updated_by INTEGER, titulo TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'enviada', parecer TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL) STRICT;
        CREATE TABLE notas (id INTEGER PRIMARY KEY, owner_id INTEGER, updated_by TEXT, texto TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL) STRICT;
        SQL)]);

    $requester = User::factory()->create(['email' => 'ana@promofarma.com.br']);
    $approver = User::factory()->create(['email' => 'ti@promofarma.com.br']);

    foreach ([$requester, $approver] as $user) {
        ProjectMember::factory()->for($project)->for($user)->create(['role' => ProjectRole::Viewer]);
    }

    AppRoleAssignment::factory()->for($project)->create(['role' => 'aprovador', 'email' => 'ti@promofarma.com.br']);

    return [$project, $requester, $approver];
}

it('lets the requester file and see only their own requests, with the default status', function (): void {
    [$project, $requester, $approver] = licenceRequestsApp();
    asApp($project, $approver)->postJson(apiUrl($project, '/db/tables/solicitacoes'), ['data' => ['titulo' => 'Do TI']]);

    asApp($project, $requester)->postJson(apiUrl($project, '/db/tables/solicitacoes'), ['data' => ['titulo' => 'Claude']])
        ->assertCreated()
        ->assertJsonPath('status', 'enviada')
        ->assertJsonPath('updated_by', $requester->id);

    asApp($project, $requester)->getJson(apiUrl($project, '/db/tables/solicitacoes'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.titulo', 'Claude');
    asApp($project, $requester)->postJson(apiUrl($project, '/db/queries/todas'))->assertJsonCount(1, 'data');
});

it('lets the approver read every request and decide it', function (): void {
    [$project, $requester, $approver] = licenceRequestsApp();
    $id = asApp($project, $requester)->postJson(apiUrl($project, '/db/tables/solicitacoes'), ['data' => ['titulo' => 'Claude']])->json('id');

    asApp($project, $approver)->getJson(apiUrl($project, '/db/tables/solicitacoes'))->assertJsonCount(1, 'data');
    asApp($project, $approver)->getJson(apiUrl($project, "/db/tables/solicitacoes/{$id}"))->assertOk();
    asApp($project, $approver)->postJson(apiUrl($project, '/db/queries/todas'))->assertJsonCount(1, 'data');

    asApp($project, $approver)->patchJson(apiUrl($project, "/db/tables/solicitacoes/{$id}"), ['data' => ['status' => 'aprovada', 'parecer' => 'Ok']])
        ->assertOk()
        ->assertJsonPath('status', 'aprovada')
        ->assertJsonPath('owner_id', $requester->id)
        ->assertJsonPath('updated_by', $approver->id);
});

it('keeps the decision columns for the approver', function (): void {
    [$project, $requester] = licenceRequestsApp();
    $id = asApp($project, $requester)->postJson(apiUrl($project, '/db/tables/solicitacoes'), ['data' => ['titulo' => 'Claude']])->json('id');

    asApp($project, $requester)->postJson(apiUrl($project, '/db/tables/solicitacoes'), ['data' => ['titulo' => 'X', 'status' => 'aprovada']])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'forbidden');
    asApp($project, $requester)->patchJson(apiUrl($project, "/db/tables/solicitacoes/{$id}"), ['data' => ['parecer' => 'Eu mesmo aprovo']])
        ->assertForbidden();
    asApp($project, $requester)->patchJson(apiUrl($project, "/db/tables/solicitacoes/{$id}"), ['data' => ['titulo' => 'Claude Pro']])
        ->assertOk();
});

it('never lets the approver delete a request someone else filed', function (): void {
    [$project, $requester, $approver] = licenceRequestsApp();
    $id = asApp($project, $requester)->postJson(apiUrl($project, '/db/tables/solicitacoes'), ['data' => ['titulo' => 'Claude']])->json('id');

    asApp($project, $approver)->deleteJson(apiUrl($project, "/db/tables/solicitacoes/{$id}"))->assertNotFound();
    asApp($project, $requester)->deleteJson(apiUrl($project, "/db/tables/solicitacoes/{$id}"))->assertNoContent();
});

it('ignores an updated_by the app sends', function (): void {
    [$project, $requester] = licenceRequestsApp();

    asApp($project, $requester)->postJson(apiUrl($project, '/db/tables/solicitacoes'), ['data' => ['titulo' => 'Claude', 'updated_by' => 999]])
        ->assertCreated()
        ->assertJsonPath('updated_by', $requester->id);
});

it('lets the requester send back the decision columns unchanged', function (): void {
    [$project, $requester] = licenceRequestsApp();
    $row = asApp($project, $requester)->postJson(apiUrl($project, '/db/tables/solicitacoes'), ['data' => ['titulo' => 'Claude']])->json();

    asApp($project, $requester)->patchJson(apiUrl($project, "/db/tables/solicitacoes/{$row['id']}"), ['data' => ['titulo' => 'Claude Pro', 'status' => 'enviada', 'parecer' => null]])
        ->assertOk()
        ->assertJsonPath('titulo', 'Claude Pro');
    asApp($project, $requester)->patchJson(apiUrl($project, "/db/tables/solicitacoes/{$row['id']}"), ['data' => ['status' => 'aprovada']])
        ->assertForbidden();
});

it('leaves updated_by to the app in tables no role manages', function (): void {
    [$project, $requester] = licenceRequestsApp();

    asApp($project, $requester)->postJson(apiUrl($project, '/db/tables/notas'), ['data' => ['texto' => 'x', 'updated_by' => 'Ana']])
        ->assertCreated()
        ->assertJsonPath('updated_by', 'Ana');
});

it('lets everyone change a shared table but keeps its manager columns for the role', function (): void {
    $project = Project::factory()->create();
    Version::factory()->for($project)->create(['number' => 1, 'app_config' => [
        'roles' => ['gerente' => 'Gerente'],
        'tables' => ['precos' => ['access' => 'shared', 'managedBy' => ['gerente'], 'managerColumns' => ['preco']]],
        'queries' => [],
    ]]);
    app(AppMigrator::class)->migrate(app(AppDatabase::class)->connect($project, AppEnvironment::Preview), [AppMigrationData::fromFile('001_precos.sql', <<<'SQL'
        CREATE TABLE precos (id INTEGER PRIMARY KEY, owner_id INTEGER, updated_by INTEGER, produto TEXT NOT NULL, preco INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL, updated_at TEXT NOT NULL) STRICT;
        SQL)]);
    $ana = User::factory()->create(['email' => 'ana@promofarma.com.br']);
    $bia = User::factory()->create(['email' => 'bia@promofarma.com.br']);
    foreach ([$ana, $bia] as $user) {
        ProjectMember::factory()->for($project)->for($user)->create(['role' => ProjectRole::Viewer]);
    }
    AppRoleAssignment::factory()->for($project)->create(['role' => 'gerente', 'email' => 'bia@promofarma.com.br']);

    asApp($project, $ana)->postJson(apiUrl($project, '/db/tables/precos'), ['data' => ['produto' => 'Dorflex', 'preco' => 990]])->assertForbidden();
    $id = asApp($project, $ana)->postJson(apiUrl($project, '/db/tables/precos'), ['data' => ['produto' => 'Dipirona']])->assertCreated()->json('id');

    asApp($project, $bia)->patchJson(apiUrl($project, "/db/tables/precos/{$id}"), ['data' => ['produto' => 'Dipirona 1g']])->assertOk();
    asApp($project, $ana)->patchJson(apiUrl($project, "/db/tables/precos/{$id}"), ['data' => ['preco' => 990]])->assertForbidden();
    asApp($project, $ana)->patchJson(apiUrl($project, "/db/tables/precos/{$id}"), ['data' => ['produto' => 'Dipirona 500mg', 'preco' => 0]])->assertOk();
    asApp($project, $bia)->patchJson(apiUrl($project, "/db/tables/precos/{$id}"), ['data' => ['preco' => 990]])
        ->assertOk()->assertJsonPath('preco', 990)->assertJsonPath('updated_by', $bia->id);
});

/**
 * Requests of several departments: IT sees them all, the manager of a department sees its own
 * department's (from Entra or from the scope of the assignment), and each person's direct manager
 * sees what they filed.
 *
 * @param  array<int, array<string, mixed>>  $managedBy
 * @return array{0: Project, 1: User} the project and a requester of Compras
 */
function departmentRequestsApp(array $managedBy): array
{
    $project = Project::factory()->create();
    Version::factory()->for($project)->create(['number' => 1, 'app_config' => [
        'roles' => ['gestor' => 'Gestor do setor'],
        'tables' => ['pedidos' => ['access' => 'per-user', 'managedBy' => $managedBy, 'managerColumns' => ['status']]],
        'queries' => ['todos' => ['sql' => 'SELECT setor FROM pedidos ORDER BY id', 'params' => []]],
    ]]);
    app(AppMigrator::class)->migrate(app(AppDatabase::class)->connect($project, AppEnvironment::Preview), [AppMigrationData::fromFile('001_pedidos.sql', <<<'SQL'
        CREATE TABLE pedidos (id INTEGER PRIMARY KEY, owner_id INTEGER, updated_by INTEGER, setor TEXT NOT NULL, gestor_email TEXT,
            status TEXT NOT NULL DEFAULT 'enviado', created_at TEXT NOT NULL, updated_at TEXT NOT NULL) STRICT;
        SQL)]);

    $requester = User::factory()->create(['email' => 'ana@promofarma.com.br', 'department' => 'Compras', 'manager_email' => 'chefe@promofarma.com.br']);
    ProjectMember::factory()->for($project)->for($requester)->create(['role' => ProjectRole::Viewer]);

    foreach (['Compras', 'Financeiro', 'Logística'] as $setor) {
        asApp($project, $requester)->postJson(apiUrl($project, '/db/tables/pedidos'), ['data' => ['setor' => $setor, 'gestor_email' => $setor === 'Compras' ? 'chefe@promofarma.com.br' : 'outro@promofarma.com.br']])->assertCreated();
    }

    return [$project, $requester];
}

function memberWith(Project $project, array $attributes): User
{
    $user = User::factory()->create($attributes);
    ProjectMember::factory()->for($project)->for($user)->create(['role' => ProjectRole::Viewer]);

    return $user;
}

it('lets a manager of a department, from Entra, see and decide only that department', function (): void {
    [$project] = departmentRequestsApp([['role' => 'gestor', 'match' => ['setor' => 'user.department']]]);
    $bia = memberWith($project, ['email' => 'bia@promofarma.com.br', 'department' => 'Compras']);
    AppRoleAssignment::factory()->for($project)->create(['role' => 'gestor', 'email' => 'bia@promofarma.com.br']);

    asApp($project, $bia)->getJson(apiUrl($project, '/db/tables/pedidos'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.setor', 'Compras');
    asApp($project, $bia)->postJson(apiUrl($project, '/db/queries/todos'))->assertJsonCount(1, 'data');
    asApp($project, $bia)->patchJson(apiUrl($project, '/db/tables/pedidos/1'), ['data' => ['status' => 'aprovado']])->assertOk();
    asApp($project, $bia)->patchJson(apiUrl($project, '/db/tables/pedidos/2'), ['data' => ['status' => 'aprovado']])->assertNotFound();
    asApp($project, $bia)->postJson(apiUrl($project, '/db/tables/pedidos'), ['data' => ['setor' => 'Compras', 'status' => 'aprovado']])->assertForbidden();
});

it('lets the direct manager decide what their people filed, with no role', function (): void {
    [$project] = departmentRequestsApp([['match' => ['gestor_email' => 'user.email']]]);
    $chefe = memberWith($project, ['email' => 'chefe@promofarma.com.br']);

    asApp($project, $chefe)->getJson(apiUrl($project, '/db/tables/pedidos'))->assertJsonCount(1, 'data');
    asApp($project, $chefe)->patchJson(apiUrl($project, '/db/tables/pedidos/1'), ['data' => ['status' => 'aprovado']])->assertOk()->assertJsonPath('status', 'aprovado');
});

it('lets the scopes of a manager add up', function (): void {
    [$project] = departmentRequestsApp([['role' => 'gestor', 'match' => ['setor' => 'scope.setor']]]);
    $bia = memberWith($project, ['email' => 'bia@promofarma.com.br']);
    AppRoleAssignment::factory()->for($project)->create(['role' => 'gestor', 'email' => 'bia@promofarma.com.br', 'scope' => '{"setor":"Compras"}']);
    AppRoleAssignment::factory()->for($project)->create(['role' => 'gestor', 'email' => 'bia@promofarma.com.br', 'scope' => '{"setor":"Logística"}']);

    asApp($project, $bia)->getJson(apiUrl($project, '/db/tables/pedidos'))->assertJsonCount(2, 'data');
    asApp($project, $bia)->postJson(apiUrl($project, '/db/queries/todos'))->assertJsonPath('data', [['setor' => 'Compras'], ['setor' => 'Logística']]);
});

it('gives nothing to a manager whose profile lacks the value', function (): void {
    [$project] = departmentRequestsApp([['role' => 'gestor', 'match' => ['setor' => 'user.department']]]);
    $bia = memberWith($project, ['email' => 'bia@promofarma.com.br', 'department' => null]);
    AppRoleAssignment::factory()->for($project)->create(['role' => 'gestor', 'email' => 'bia@promofarma.com.br']);

    asApp($project, $bia)->getJson(apiUrl($project, '/db/tables/pedidos'))->assertJsonCount(0, 'data');
});

it('gives a condition of a role nothing to someone of the same department without it', function (): void {
    [$project, $requester] = departmentRequestsApp([['role' => 'gestor', 'match' => ['setor' => 'user.department']]]);
    $bruno = memberWith($project, ['email' => 'bruno@promofarma.com.br', 'department' => 'Compras']);
    $id = asApp($project, $bruno)->postJson(apiUrl($project, '/db/tables/pedidos'), ['data' => ['setor' => 'Compras']])->json('id');

    asApp($project, $requester)->getJson(apiUrl($project, '/db/tables/pedidos'))->assertJsonCount(3, 'data');
    asApp($project, $requester)->getJson(apiUrl($project, "/db/tables/pedidos/{$id}"))->assertNotFound();
    asApp($project, $requester)->patchJson(apiUrl($project, '/db/tables/pedidos/1'), ['data' => ['status' => 'aprovado']])->assertForbidden();
});

it('gives the role to the members of a group it is assigned to', function (): void {
    [$project] = departmentRequestsApp([['role' => 'gestor', 'match' => ['setor' => 'user.department']]]);
    $bia = memberWith($project, ['email' => 'bia@promofarma.com.br', 'department' => 'Compras']);
    $group = Group::factory()->create();
    $bia->groups()->attach($group);
    AppRoleAssignment::factory()->for($project)->create(['role' => 'gestor', 'email' => null, 'group_id' => $group->id]);

    asApp($project, $bia)->getJson(apiUrl($project, '/db/tables/pedidos'))->assertJsonCount(1, 'data');
    asApp($project, $bia)->patchJson(apiUrl($project, '/db/tables/pedidos/1'), ['data' => ['status' => 'aprovado']])->assertOk();
});

it('lets the project owner manage a table the built-in admin role manages', function (): void {
    [$project] = departmentRequestsApp(['admin']);

    asApp($project, $project->owner)->getJson(apiUrl($project, '/db/tables/pedidos'))->assertJsonCount(3, 'data');
    asApp($project, $project->owner)->patchJson(apiUrl($project, '/db/tables/pedidos/2'), ['data' => ['status' => 'aprovado']])->assertOk();
});

it('keeps a quote in a scope value from reaching other rows in queries', function (): void {
    [$project, $requester] = departmentRequestsApp([['role' => 'gestor', 'match' => ['setor' => 'scope.setor']]]);
    asApp($project, $requester)->postJson(apiUrl($project, '/db/tables/pedidos'), ['data' => ['setor' => "D'Ávila"]])->assertCreated();
    $bia = memberWith($project, ['email' => 'bia@promofarma.com.br']);
    AppRoleAssignment::factory()->for($project)->create(['role' => 'gestor', 'email' => 'bia@promofarma.com.br', 'scope' => json_encode(['setor' => "D'Ávila"], JSON_UNESCAPED_UNICODE)]);

    asApp($project, $bia)->postJson(apiUrl($project, '/db/queries/todos'))->assertJsonPath('data', [['setor' => "D'Ávila"]]);
});

it('never lets a person manage their own rows through a condition', function (): void {
    [$project] = departmentRequestsApp([['match' => ['gestor_email' => 'user.email']]]);
    $esperto = memberWith($project, ['email' => 'esperto@promofarma.com.br']);

    $id = asApp($project, $esperto)->postJson(apiUrl($project, '/db/tables/pedidos'), ['data' => ['setor' => 'Compras', 'gestor_email' => 'esperto@promofarma.com.br']])
        ->assertCreated()->json('id');

    asApp($project, $esperto)->patchJson(apiUrl($project, "/db/tables/pedidos/{$id}"), ['data' => ['status' => 'aprovado']])->assertForbidden();
});

it('keeps the matched columns as they were filed', function (): void {
    [$project, $requester] = departmentRequestsApp([['match' => ['gestor_email' => 'user.email']]]);
    $chefe = memberWith($project, ['email' => 'chefe@promofarma.com.br']);

    asApp($project, $requester)->patchJson(apiUrl($project, '/db/tables/pedidos/2'), ['data' => ['gestor_email' => 'chefe@promofarma.com.br']])->assertForbidden();
    asApp($project, $chefe)->patchJson(apiUrl($project, '/db/tables/pedidos/1'), ['data' => ['gestor_email' => 'outro@promofarma.com.br', 'status' => 'aprovado']])->assertForbidden();
    asApp($project, $requester)->patchJson(apiUrl($project, '/db/tables/pedidos/1'), ['data' => ['gestor_email' => 'chefe@promofarma.com.br']])->assertOk();
});

it('matches emails whatever their case', function (): void {
    [$project] = departmentRequestsApp([['match' => ['gestor_email' => 'user.email']]]);
    $chefe = memberWith($project, ['email' => 'Chefe@Promofarma.com.br']);

    asApp($project, $chefe)->getJson(apiUrl($project, '/db/tables/pedidos'))->assertJsonCount(1, 'data');
});

it('lets only the creator or a manager of every row delete a row of a managed shared table', function (): void {
    $project = Project::factory()->create();
    Version::factory()->for($project)->create(['number' => 1, 'app_config' => [
        'roles' => ['ti' => 'TI'],
        'tables' => ['pedidos' => ['access' => 'shared', 'managedBy' => ['ti'], 'managerColumns' => ['status']]],
        'queries' => [],
    ]]);
    app(AppMigrator::class)->migrate(app(AppDatabase::class)->connect($project, AppEnvironment::Preview), [AppMigrationData::fromFile('001_pedidos.sql', <<<'SQL'
        CREATE TABLE pedidos (id INTEGER PRIMARY KEY, owner_id INTEGER, updated_by INTEGER, item TEXT, status TEXT NOT NULL DEFAULT 'enviado',
            created_at TEXT NOT NULL, updated_at TEXT NOT NULL) STRICT;
        SQL)]);
    $ana = memberWith($project, ['email' => 'ana@promofarma.com.br']);
    $bruno = memberWith($project, ['email' => 'bruno@promofarma.com.br']);
    $ti = memberWith($project, ['email' => 'ti@promofarma.com.br']);
    AppRoleAssignment::factory()->for($project)->create(['role' => 'ti', 'email' => 'ti@promofarma.com.br']);

    $first = asApp($project, $ana)->postJson(apiUrl($project, '/db/tables/pedidos'), ['data' => ['item' => 'a']])->json('id');
    $second = asApp($project, $ana)->postJson(apiUrl($project, '/db/tables/pedidos'), ['data' => ['item' => 'b']])->json('id');

    asApp($project, $bruno)->deleteJson(apiUrl($project, "/db/tables/pedidos/{$first}"))->assertNotFound();
    asApp($project, $ana)->deleteJson(apiUrl($project, "/db/tables/pedidos/{$first}"))->assertNoContent();
    asApp($project, $ti)->deleteJson(apiUrl($project, "/db/tables/pedidos/{$second}"))->assertNoContent();
});

it('lets a viewer read every row, or the rows they match, and change none', function (): void {
    [$project] = departmentRequestsApp([['match' => ['gestor_email' => 'user.email']]]);
    $version = $project->versions()->sole();
    $config = $version->app_config;
    $config['roles']['ti'] = 'TI';
    $config['tables']['pedidos']['viewedBy'] = ['ti'];
    $version->update(['app_config' => $config]);
    $ti = memberWith($project, ['email' => 'ti@promofarma.com.br']);
    AppRoleAssignment::factory()->for($project)->create(['role' => 'ti', 'email' => 'ti@promofarma.com.br']);

    asApp($project, $ti)->getJson(apiUrl($project, '/db/tables/pedidos'))->assertJsonCount(3, 'data');
    asApp($project, $ti)->getJson(apiUrl($project, '/db/tables/pedidos/2'))->assertOk();
    asApp($project, $ti)->postJson(apiUrl($project, '/db/queries/todos'))->assertJsonCount(3, 'data');
    asApp($project, $ti)->patchJson(apiUrl($project, '/db/tables/pedidos/2'), ['data' => ['status' => 'aprovado']])->assertNotFound();
    asApp($project, $ti)->deleteJson(apiUrl($project, '/db/tables/pedidos/2'))->assertNotFound();
});

it('lets a viewer through a condition read only the rows they match', function (): void {
    [$project] = departmentRequestsApp(['gestor']);
    $version = $project->versions()->sole();
    $config = $version->app_config;
    $config['tables']['pedidos']['viewedBy'] = [['match' => ['setor' => 'user.department']]];
    $version->update(['app_config' => $config]);
    $carla = memberWith($project, ['email' => 'carla@promofarma.com.br', 'department' => 'Logística']);

    asApp($project, $carla)->getJson(apiUrl($project, '/db/tables/pedidos'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.setor', 'Logística');
    asApp($project, $carla)->postJson(apiUrl($project, '/db/queries/todos'))->assertJsonPath('data', [['setor' => 'Logística']]);
    asApp($project, $carla)->patchJson(apiUrl($project, '/db/tables/pedidos/3'), ['data' => ['status' => 'aprovado']])->assertNotFound();
});
