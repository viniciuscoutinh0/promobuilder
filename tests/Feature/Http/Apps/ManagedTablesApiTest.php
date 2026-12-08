<?php

declare(strict_types=1);

use App\Data\AppData\AppMigrationData;
use App\Enums\AppEnvironment;
use App\Enums\ProjectRole;
use App\Models\AppRoleAssignment;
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

    $id = asApp($project, $ana)->postJson(apiUrl($project, '/db/tables/precos'), ['data' => ['produto' => 'Dipirona']])->assertCreated()->json('id');

    asApp($project, $bia)->patchJson(apiUrl($project, "/db/tables/precos/{$id}"), ['data' => ['produto' => 'Dipirona 1g']])->assertOk();
    asApp($project, $ana)->patchJson(apiUrl($project, "/db/tables/precos/{$id}"), ['data' => ['preco' => 990]])->assertForbidden();
    asApp($project, $bia)->patchJson(apiUrl($project, "/db/tables/precos/{$id}"), ['data' => ['preco' => 990]])
        ->assertOk()->assertJsonPath('preco', 990)->assertJsonPath('updated_by', $bia->id);
});
