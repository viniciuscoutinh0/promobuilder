<?php

declare(strict_types=1);

use App\Actions\Publishing\PublishVersion;
use App\Actions\Publishing\RollbackPublication;
use App\Enums\AppAccess;
use App\Enums\PublicationChange;
use App\Exceptions\Publishing\ProductionMigrationFailed;
use App\Livewire\Projects\Publish;
use App\Models\Group;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\Version;
use Livewire\Livewire;

usesTemporaryAppDatabases();

it('publishes the newest successful version by default and shows the app address', function (): void {
    $project = Project::factory()->create(['slug' => 'painel']);
    Version::factory()->for($project)->create(['number' => 1]);
    $newest = Version::factory()->for($project)->create(['number' => 2]);
    Version::factory()->for($project)->failedBuild()->create(['number' => 3]);

    Livewire::actingAs($project->owner)->test(Publish::class, ['project' => $project])
        ->call('open')
        ->assertSet('versionId', $newest->id)
        ->call('publish')
        ->assertHasNoErrors()
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => str_starts_with($params['slots']['text'], 'Versão 2 publicada.'))
        ->assertSee('http://painel.apps.test');
});

it('refuses to publish a version without a successful build', function (): void {
    $project = Project::factory()->create();
    $failed = Version::factory()->for($project)->failedBuild()->create(['number' => 1]);

    Livewire::actingAs($project->owner)->test(Publish::class, ['project' => $project])
        ->set('versionId', $failed->id)
        ->call('publish')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => str_starts_with($params['slots']['text'], 'Só versões com build concluído'));
});

it('rolls back to the previously published version', function (): void {
    $project = Project::factory()->create();
    $first = Version::factory()->for($project)->create(['number' => 1]);
    app(PublishVersion::class)->handle($first, $project->owner);
    app(PublishVersion::class)->handle(Version::factory()->for($project)->create(['number' => 2]), $project->owner);

    Livewire::actingAs($project->owner)->test(Publish::class, ['project' => $project->refresh()])
        ->assertSee('Voltar para a v1')
        ->call('rollback')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => str_starts_with($params['slots']['text'], 'Produção voltou para a versão 1.'));
});

it('tells the publisher when production refuses the migrations of a rollback', function (): void {
    $project = Project::factory()->create();
    $rollback = Mockery::mock(RollbackPublication::class);
    $rollback->shouldReceive('handle')->andThrow(ProductionMigrationFailed::because('the production database is busy or unavailable. Try again.'));
    app()->instance(RollbackPublication::class, $rollback);

    Livewire::actingAs($project->owner)->test(Publish::class, ['project' => $project])
        ->call('rollback')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => str_starts_with($params['slots']['text'], 'O banco de produção não aceitou'));
});

it('takes the app offline', function (): void {
    $project = Project::factory()->create();
    app(PublishVersion::class)->handle(Version::factory()->for($project)->create(), $project->owner);

    Livewire::actingAs($project->owner)->test(Publish::class, ['project' => $project->refresh()])
        ->call('unpublish')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => str_starts_with($params['slots']['text'], 'App tirado do ar.'));
});

it('does not let viewers publish, roll back or take the app offline', function (): void {
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->create();
    app(PublishVersion::class)->handle($version, $project->owner);
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    Livewire::actingAs($viewer)->test(Publish::class, ['project' => $project->refresh()])
        ->call('unpublish')
        ->call('publish');

    expect($project->refresh()->published_version_id)->toBe($version->id)
        ->and($project->deployments()->count())->toBe(1);
});

it('lets the owner choose who opens the app', function (): void {
    $project = Project::factory()->create();
    $user = User::factory()->create();
    $group = Group::factory()->create();

    Livewire::actingAs($project->owner)->test(Publish::class, ['project' => $project])
        ->call('open')
        ->set('form.access', AppAccess::Restricted->value)
        ->set('form.user_ids', [$user->id])
        ->set('form.group_ids', [$group->id])
        ->call('saveAccess')
        ->assertHasNoErrors()
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => str_starts_with($params['slots']['text'], 'Acesso ao app salvo.'));

    expect($project->appUsers()->pluck('users.id')->all())->toBe([$user->id])
        ->and($project->appGroups()->pluck('groups.id')->all())->toBe([$group->id]);
});

it('lets the owner open the app to anyone without login', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Publish::class, ['project' => $project])
        ->call('open')
        ->assertSee('Qualquer pessoa, sem login')
        ->assertSee('Quem não entra fica anônimo.')
        ->set('form.access', AppAccess::Public->value)
        ->call('saveAccess')
        ->assertHasNoErrors();

    expect($project->refresh()->app_access)->toBe(AppAccess::Public);
});

it('validates the access choice', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Publish::class, ['project' => $project])
        ->set('form.access', 'everyone')
        ->set('form.user_ids', [999])
        ->call('saveAccess')
        ->assertHasErrors(['form.access', 'form.user_ids.0']);
});

it('does not let editors change who opens the app', function (): void {
    $project = Project::factory()->create();
    $editor = ProjectMember::factory()->for($project)->create()->user;

    Livewire::actingAs($editor)->test(Publish::class, ['project' => $project])
        ->set('form.access', AppAccess::Company->value)
        ->call('saveAccess');

    expect($project->refresh()->app_access)->toBe(AppAccess::Restricted);
});

it('stops answering users removed from the project', function (): void {
    $project = Project::factory()->create();
    $member = ProjectMember::factory()->for($project)->create();
    $component = Livewire::actingAs($member->user)->test(Publish::class, ['project' => $project]);
    $member->delete();

    $component->call('open')->assertForbidden();
});

it('shows who was chosen to open the app only to the owner', function (): void {
    $project = Project::factory()->create();
    $project->appUsers()->attach($chosen = User::factory()->create());
    $editor = ProjectMember::factory()->for($project)->create()->user;

    Livewire::actingAs($editor)->test(Publish::class, ['project' => $project])
        ->call('open')
        ->assertSet('form.user_ids', []);

    Livewire::actingAs($project->owner)->test(Publish::class, ['project' => $project])
        ->call('open')
        ->assertSet('form.user_ids', [$chosen->id]);
});

it('asks before publishing migrations that remove production data', function (): void {
    $project = Project::factory()->create();
    $create = ['name' => '001_tasks.sql', 'sql' => 'CREATE TABLE tasks (id INTEGER PRIMARY KEY, owner_id INTEGER, created_at TEXT, updated_at TEXT) STRICT;'];
    app(PublishVersion::class)->handle(Version::factory()->for($project)->create(['number' => 1, 'app_migrations' => [$create]]), $project->owner);
    $dropping = Version::factory()->for($project)->create(['number' => 2, 'app_migrations' => [$create, ['name' => '002_drop.sql', 'sql' => 'DROP TABLE tasks;']]]);

    $component = Livewire::actingAs($project->owner)->test(Publish::class, ['project' => $project->refresh()])
        ->set('versionId', $dropping->id)
        ->call('publish')
        ->assertSet('confirming', PublicationChange::Publish)
        ->assertSee('DROP TABLE tasks');

    expect($project->refresh()->published_version_id)->not->toBe($dropping->id);

    $component->call('confirm')->assertSet('confirming', null);

    expect($project->refresh()->published_version_id)->toBe($dropping->id);
});

it('tells that a published app can be installed from Chrome, but not a presentation', function (Closure $make, bool $installable): void {
    $project = $make();
    $version = Version::factory()->for($project)->create();
    app(PublishVersion::class)->handle($version, $project->owner);

    $page = Livewire::actingAs($project->owner)->test(Publish::class, ['project' => $project->refresh()]);

    $installable
        ? $page->assertSee('Dá para instalar como app no Chrome')
        : $page->assertDontSee('Dá para instalar como app no Chrome');
})->with([
    'app' => [fn () => Project::factory()->create(), true],
    'presentation' => [fn () => Project::factory()->deck()->create(), false],
]);
