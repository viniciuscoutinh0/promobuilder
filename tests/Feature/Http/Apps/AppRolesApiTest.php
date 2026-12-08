<?php

declare(strict_types=1);

use App\Enums\AppEnvironment;
use App\Enums\ProjectRole;
use App\Models\AppRoleAssignment;
use App\Models\Group;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\Version;

/**
 * A project whose newest build declares the "aprovador" role, and a member who may open its preview.
 */
function appWithRoles(): Project
{
    config()->set('promobuilder.invite_domains', ['promofarma.com.br']);
    $project = Project::factory()->create();
    Version::factory()->for($project)->create(['number' => 1, 'app_config' => ['tables' => [], 'queries' => [], 'roles' => ['aprovador' => 'Aprova as solicitações']]]);

    return $project;
}

function memberOf(Project $project, string $email): User
{
    $user = User::factory()->create(['email' => $email]);
    ProjectMember::factory()->for($project)->for($user)->create(['role' => ProjectRole::Viewer]);

    return $user;
}

it('makes the project owner the admin of the app, with no assignment', function (): void {
    $project = appWithRoles();

    asApp($project)->getJson(apiUrl($project, '/me'))->assertOk()->assertJsonPath('roles', ['admin']);
});

it('gives a role assigned to an email to the person who signs in with it', function (): void {
    $project = appWithRoles();

    asApp($project)->postJson(apiUrl($project, '/roles/assign'), ['role' => 'aprovador', 'email' => 'Ana@promofarma.com.br'])
        ->assertCreated();
    $ana = memberOf($project, 'ana@promofarma.com.br');

    asApp($project, $ana)->getJson(apiUrl($project, '/me'))->assertJsonPath('roles', ['aprovador']);
    expect(AppRoleAssignment::query()->sole())
        ->email->toBe('ana@promofarma.com.br')
        ->assigned_by->toBe($project->owner_id)
        ->environment->toBe(AppEnvironment::Preview);
});

it('gives a role assigned to a group to its members only while they are in it', function (): void {
    $project = appWithRoles();
    $bruno = memberOf($project, 'bruno@promofarma.com.br');
    $ti = Group::factory()->create(['name' => 'TI']);
    $ti->users()->attach($bruno);

    asApp($project)->getJson(apiUrl($project, '/roles/groups'))->assertOk()->assertJson(['data' => [['id' => $ti->id, 'name' => 'TI']]]);
    asApp($project)->postJson(apiUrl($project, '/roles/assign'), ['role' => 'aprovador', 'groupId' => $ti->id])->assertCreated();

    asApp($project, $bruno)->getJson(apiUrl($project, '/me'))->assertJsonPath('roles', ['aprovador']);

    $ti->users()->detach($bruno);
    asApp($project, $bruno)->getJson(apiUrl($project, '/me'))->assertJsonPath('roles', []);
});

it('lists the roles of the app with their holders', function (): void {
    $project = appWithRoles();
    memberOf($project, 'ana@promofarma.com.br');
    asApp($project)->postJson(apiUrl($project, '/roles/assign'), ['role' => 'aprovador', 'email' => 'ana@promofarma.com.br']);
    asApp($project)->postJson(apiUrl($project, '/roles/assign'), ['role' => 'aprovador', 'email' => 'nunca@promofarma.com.br']);

    asApp($project)->getJson(apiUrl($project, '/roles'))
        ->assertOk()
        ->assertJsonPath('data.0.name', 'admin')
        ->assertJsonPath('data.0.holders.0', ['email' => $project->owner->email, 'groupId' => null, 'groupName' => null, 'scope' => null, 'owner' => true, 'canOpen' => true])
        ->assertJsonPath('data.1.name', 'aprovador')
        ->assertJsonPath('data.1.description', 'Aprova as solicitações')
        ->assertJsonPath('data.1.holders.0.email', 'ana@promofarma.com.br')
        ->assertJsonPath('data.1.holders.0.canOpen', true)
        ->assertJsonPath('data.1.holders.1.email', 'nunca@promofarma.com.br')
        ->assertJsonPath('data.1.holders.1.canOpen', false);
});

it('takes a role back', function (): void {
    $project = appWithRoles();
    $ana = memberOf($project, 'ana@promofarma.com.br');
    asApp($project)->postJson(apiUrl($project, '/roles/assign'), ['role' => 'aprovador', 'email' => 'ana@promofarma.com.br']);

    asApp($project)->postJson(apiUrl($project, '/roles/revoke'), ['role' => 'aprovador', 'email' => 'ana@promofarma.com.br'])->assertNoContent();

    asApp($project, $ana)->getJson(apiUrl($project, '/me'))->assertJsonPath('roles', []);
});

it('assigns a role to the same holder only once', function (): void {
    $project = appWithRoles();

    asApp($project)->postJson(apiUrl($project, '/roles/assign'), ['role' => 'aprovador', 'email' => 'ana@promofarma.com.br'])->assertCreated();
    asApp($project)->postJson(apiUrl($project, '/roles/assign'), ['role' => 'aprovador', 'email' => 'ana@promofarma.com.br'])->assertOk();

    expect(AppRoleAssignment::query()->count())->toBe(1);
});

it('lets only the admins of the app assign and take back roles', function (): void {
    $project = appWithRoles();
    $ana = memberOf($project, 'ana@promofarma.com.br');

    asApp($project, $ana)->postJson(apiUrl($project, '/roles/assign'), ['role' => 'aprovador', 'email' => 'ana@promofarma.com.br'])
        ->assertForbidden()->assertJsonPath('error.code', 'forbidden');
    asApp($project, $ana)->postJson(apiUrl($project, '/roles/revoke'), ['role' => 'aprovador', 'email' => 'ana@promofarma.com.br'])
        ->assertForbidden();

    asApp($project)->postJson(apiUrl($project, '/roles/assign'), ['role' => 'admin', 'email' => 'ana@promofarma.com.br'])->assertCreated();
    asApp($project, $ana)->postJson(apiUrl($project, '/roles/assign'), ['role' => 'aprovador', 'email' => 'ana@promofarma.com.br'])->assertCreated();
});

it('refuses a role the app does not declare, an outside email and an unknown group', function (array $body, string $field): void {
    $project = appWithRoles();

    asApp($project)->postJson(apiUrl($project, '/roles/assign'), $body)->assertUnprocessable()->assertJsonStructure(['error' => ['fields' => [$field]]]);
})->with([
    'undeclared role' => [['role' => 'gestor', 'email' => 'ana@promofarma.com.br'], 'role'],
    'outside email' => [['role' => 'aprovador', 'email' => 'ana@gmail.com'], 'email'],
    'unknown group' => [['role' => 'aprovador', 'groupId' => 999], 'groupId'],
    'no holder' => [['role' => 'aprovador'], 'email'],
    'both holders' => [['role' => 'aprovador', 'email' => 'ana@promofarma.com.br', 'groupId' => 1], 'email'],
]);

it('keeps the assignments of a role the newest build dropped, and uses them again when it comes back', function (): void {
    $project = appWithRoles();
    $ana = memberOf($project, 'ana@promofarma.com.br');
    asApp($project)->postJson(apiUrl($project, '/roles/assign'), ['role' => 'aprovador', 'email' => 'ana@promofarma.com.br']);

    $dropped = Version::factory()->for($project)->create(['number' => 2, 'app_config' => ['tables' => [], 'queries' => [], 'roles' => []]]);
    asApp($project, $ana)->getJson(apiUrl($project, '/me'))->assertJsonPath('roles', []);

    $dropped->delete();
    asApp($project, $ana)->getJson(apiUrl($project, '/me'))->assertJsonPath('roles', ['aprovador']);
});

it('keeps the roles of the preview apart from those of the published app', function (): void {
    $project = appWithRoles();
    $ana = memberOf($project, 'ana@promofarma.com.br');
    AppRoleAssignment::factory()->for($project)->create(['environment' => AppEnvironment::Production, 'role' => 'aprovador', 'email' => 'ana@promofarma.com.br']);

    asApp($project, $ana)->getJson(apiUrl($project, '/me'))->assertJsonPath('roles', []);
});

it('gives no role to platform admins who do not hold one', function (): void {
    $project = appWithRoles();
    $admin = User::factory()->admin()->create();

    asApp($project, $admin)->getJson(apiUrl($project, '/me'))->assertJsonPath('roles', []);
});

it('limits a role to a scope, as many scopes as the holder needs', function (): void {
    $project = appWithRoles();

    asApp($project)->postJson(apiUrl($project, '/roles/assign'), ['role' => 'aprovador', 'email' => 'ana@promofarma.com.br', 'scope' => ['setor' => 'Compras']])->assertCreated();
    asApp($project)->postJson(apiUrl($project, '/roles/assign'), ['role' => 'aprovador', 'email' => 'ana@promofarma.com.br', 'scope' => ['setor' => 'Logística']])->assertCreated();
    asApp($project)->postJson(apiUrl($project, '/roles/assign'), ['role' => 'aprovador', 'email' => 'ana@promofarma.com.br', 'scope' => ['setor' => 'Compras']])->assertOk();

    asApp($project)->getJson(apiUrl($project, '/roles'))
        ->assertJsonPath('data.1.holders.0.scope', ['setor' => 'Compras'])
        ->assertJsonPath('data.1.holders.1.scope', ['setor' => 'Logística']);

    asApp($project)->postJson(apiUrl($project, '/roles/revoke'), ['role' => 'aprovador', 'email' => 'ana@promofarma.com.br', 'scope' => ['setor' => 'Compras']])->assertNoContent();

    expect(AppRoleAssignment::query()->sole()->scopeValues())->toBe(['setor' => 'Logística']);
});

it('refuses a scope that is not a small map of texts', function (mixed $scope): void {
    $project = appWithRoles();

    asApp($project)->postJson(apiUrl($project, '/roles/assign'), ['role' => 'aprovador', 'email' => 'ana@promofarma.com.br', 'scope' => $scope])
        ->assertUnprocessable()->assertJsonStructure(['error' => ['fields' => ['scope']]]);
})->with([
    'a list' => [['Compras']],
    'bad key' => [['Setor X' => 'Compras']],
    'not a text' => [['setor' => ['Compras']]],
    'too many' => [['a' => '1', 'b' => '2', 'c' => '3', 'd' => '4', 'e' => '5', 'f' => '6']],
    'too long' => [['setor' => str_repeat('x', 100), 'unidade' => str_repeat('y', 100), 'regiao' => str_repeat('z', 100)]],
]);
