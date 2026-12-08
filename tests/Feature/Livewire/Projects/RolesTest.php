<?php

declare(strict_types=1);

use App\Enums\AppEnvironment;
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
    $version = Version::factory()->for($project)->create(['number' => 1, 'app_config' => ['tables' => [], 'queries' => [], 'roles' => ['aprovador' => 'Aprova as solicitações']]]);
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

    $component->call('revoke', 'aprovador', null, $ti->id);

    expect(AppRoleAssignment::query()->count())->toBe(0);
});

it('says why an email cannot get a role', function (): void {
    $project = projectWithRoles();

    Livewire::actingAs($project->owner)->test(Roles::class, ['project' => $project])
        ->set('role', 'aprovador')
        ->set('holder', 'email')
        ->set('email', 'ana@gmail.com')
        ->call('assign')
        ->assertHasErrors('email');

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
