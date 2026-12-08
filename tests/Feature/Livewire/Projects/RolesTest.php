<?php

declare(strict_types=1);

use App\Enums\AppEnvironment;
use App\Enums\AppRoleRefusal;
use App\Enums\ProjectSection;
use App\Livewire\Projects\Canvas;
use App\Livewire\Projects\Roles;
use App\Models\AppRoleAssignment;
use App\Models\Group;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Version;
use Livewire\Livewire;

function projectWithRoles(): Project
{
    config()->set('promobuilder.invite_domains', ['promofarma.com.br']);
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->create(['number' => 1, 'app_config' => [
        'tables' => ['pedidos' => ['access' => 'per-user', 'managedBy' => [['role' => 'aprovador', 'match' => ['setor' => 'scope.setor']]]]],
        'queries' => [],
        'roles' => ['aprovador' => 'Aprova as solicitações'],
    ]]);
    $project->update(['published_version_id' => $version->id]);

    return $project;
}

it('shows the Papéis section only to the project owner', function (): void {
    $project = projectWithRoles();
    $editor = ProjectMember::factory()->for($project)->create()->user;

    Livewire::actingAs($project->owner)->test(Canvas::class, ['project' => $project])
        ->assertSeeHtml('data-section="'.ProjectSection::Roles->value.'"');
    Livewire::actingAs($editor)->test(Canvas::class, ['project' => $project])
        ->assertDontSeeHtml('data-section="'.ProjectSection::Roles->value.'"');
    Livewire::actingAs($editor)->test(Roles::class, ['project' => $project])->assertForbidden();
});

it('lists the roles of the app with their holders, per environment', function (): void {
    $project = projectWithRoles();
    AppRoleAssignment::factory()->for($project)->create(['environment' => AppEnvironment::Production, 'role' => 'aprovador', 'email' => 'ana@promofarma.com.br']);

    Livewire::actingAs($project->owner)->test(Roles::class, ['project' => $project])
        ->assertSee('Aprova as solicitações')
        ->assertDontSee('Nenhuma versão')
        ->assertDontSee('ana@promofarma.com.br')
        ->set('environment', AppEnvironment::Production->value)
        ->assertSee('ana@promofarma.com.br')
        ->assertSee('não pode abrir o app');
});

it('gives a role to an email or a group and takes it back', function (): void {
    $project = projectWithRoles();
    $ti = Group::factory()->create(['name' => 'TI']);

    $component = Livewire::actingAs($project->owner)->test(Roles::class, ['project' => $project])
        ->set('environment', AppEnvironment::Production->value)
        ->set('role', 'aprovador')
        ->set('holder', 'group')
        ->set('groupId', $ti->id)
        ->call('assign')
        ->assertHasNoErrors()
        ->assertSee('TI');

    expect(AppRoleAssignment::query()->sole())
        ->environment->toBe(AppEnvironment::Production)
        ->group_id->toBe($ti->id);

    $component->call('revoke', 'aprovador', null, $ti->id, null);

    expect(AppRoleAssignment::query()->count())->toBe(0);
});

it('says why an email cannot get a role', function (): void {
    $project = projectWithRoles();

    Livewire::actingAs($project->owner)->test(Roles::class, ['project' => $project])
        ->set('role', 'aprovador')
        ->set('holder', 'email')
        ->set('email', 'ana@gmail.com')
        ->call('assign')
        ->assertHasErrors(['email' => 'Só e-mails de promofarma.com.br.']);

    expect(AppRoleAssignment::query()->count())->toBe(0);
});

it('keeps showing the assignments of a role the app no longer declares', function (): void {
    $project = projectWithRoles();
    AppRoleAssignment::factory()->for($project)->create(['role' => 'gestor', 'email' => 'bia@promofarma.com.br']);

    Livewire::actingAs($project->owner)->test(Roles::class, ['project' => $project])
        ->assertSee('gestor')
        ->assertSee('bia@promofarma.com.br')
        ->assertSee('Fora do app.config.json');
});

it('shows the group picker once the owner chooses a group', function (): void {
    $project = projectWithRoles();
    Group::factory()->create(['name' => 'Financeiro']);

    Livewire::actingAs($project->owner)->test(Roles::class, ['project' => $project])
        ->assertDontSee('Escolha o grupo')
        ->set('holder', 'group')
        ->assertSee('Escolha o grupo');
});

it('falls back to the preview for an unknown environment and forgets the role picked in the other one', function (): void {
    $project = projectWithRoles();

    Livewire::actingAs($project->owner)->test(Roles::class, ['project' => $project])
        ->set('role', 'aprovador')
        ->set('environment', 'x')
        ->assertOk()
        ->assertSet('environment', 'preview')
        ->assertSet('role', '');
});

it('says the app is not published instead of listing production roles as dropped', function (): void {
    $project = projectWithRoles();
    $project->update(['published_version_id' => null]);
    AppRoleAssignment::factory()->for($project)->create(['environment' => AppEnvironment::Production, 'role' => 'aprovador', 'email' => 'ana@promofarma.com.br']);

    Livewire::actingAs($project->owner)->test(Roles::class, ['project' => $project])
        ->set('environment', AppEnvironment::Production->value)
        ->assertSee('Nenhuma versão em Produção ainda.')
        ->assertDontSee('Atribuir um papel')
        ->assertDontSee('Fora do app.config.json');
});

it('limits a scope only to the keys the table rules read', function (): void {
    $project = projectWithRoles();

    Livewire::actingAs($project->owner)->test(Roles::class, ['project' => $project])
        ->assertSee('Limitar ao campo')
        ->set('role', 'aprovador')
        ->set('email', 'ana@promofarma.com.br')
        ->set('scopeKey', 'regiao')
        ->set('scopeValue', 'Sul')
        ->call('assign')
        ->assertHasErrors(['scopeKey']);

    expect(AppRoleAssignment::query()->count())->toBe(0);
});

it('refuses a scope value too long to store', function (): void {
    $project = projectWithRoles();

    Livewire::actingAs($project->owner)->test(Roles::class, ['project' => $project])
        ->set('role', 'aprovador')
        ->set('email', 'ana@promofarma.com.br')
        ->set('scopeKey', 'setor')
        ->set('scopeValue', str_repeat('x', 101))
        ->call('assign')
        ->assertHasErrors(['scope'])
        ->assertSee(AppRoleRefusal::InvalidScope->label());

    expect(AppRoleAssignment::query()->count())->toBe(0);
});

it('hides the scope fields when no table rule reads a scope', function (): void {
    $project = projectWithRoles();
    $project->versions()->sole()->update(['app_config' => ['tables' => [], 'queries' => [], 'roles' => ['aprovador' => 'Aprova']]]);

    Livewire::actingAs($project->owner)->test(Roles::class, ['project' => $project])
        ->assertSee('Atribuir um papel')
        ->assertDontSee('Limitar ao campo');
});

it('limits a role to a scope and shows it', function (): void {
    $project = projectWithRoles();

    Livewire::actingAs($project->owner)->test(Roles::class, ['project' => $project])
        ->set('role', 'aprovador')
        ->set('email', 'ana@promofarma.com.br')
        ->set('scopeKey', 'setor')
        ->set('scopeValue', 'Compras')
        ->call('assign')
        ->assertHasNoErrors()
        ->assertSee('setor: Compras')
        ->call('revoke', 'aprovador', 'ana@promofarma.com.br', null, ['setor' => 'Compras']);

    expect(AppRoleAssignment::query()->count())->toBe(0);
});
