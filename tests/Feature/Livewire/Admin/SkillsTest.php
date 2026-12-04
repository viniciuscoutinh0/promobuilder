<?php

declare(strict_types=1);

use App\Livewire\Admin\Skills;
use App\Models\AgentSkill;
use App\Models\Group;
use App\Models\User;
use App\Services\Skills\SkillPackageLimits;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

function lawsOfUxUpload(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('laws-of-ux.zip', (string) file_get_contents(base_path('tests/fixtures/skills/laws-of-ux.zip')));
}

it('imports the laws-of-ux zip into the form, then saves it after review', function (): void {
    $admin = User::factory()->admin()->create();

    $component = Livewire::actingAs($admin)->test(Skills::class)
        ->call('create')
        ->set('package', lawsOfUxUpload())
        ->assertHasNoErrors()
        ->assertSet('form.name', 'laws-of-ux')
        ->assertSet('form.title', 'Laws Of Ux');

    expect(AgentSkill::query()->count())->toBe(0);

    $component->set('form.title', 'Laws of UX')->call('save')->assertHasNoErrors()->assertSee('Laws of UX');

    $skill = AgentSkill::query()->sole();
    expect($skill->references()->count())->toBe(5)
        ->and($skill->created_by)->toBe($admin->id);
});

it('shows why a zip was refused', function (): void {

    Livewire::actingAs(User::factory()->admin()->create())->test(Skills::class)
        ->call('create')
        ->set('package', UploadedFile::fake()->createWithContent('nada.zip', 'not a zip'))
        ->assertHasErrors(['package']);
});

it('refuses a name already used by a platform skill', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(Skills::class)
        ->call('create')
        ->set('form.name', 'design-system')
        ->set('form.title', 'Design')
        ->set('form.description', 'x')
        ->set('form.body', 'y')
        ->call('save')
        ->assertHasErrors(['form.name']);
});

it('counts the instructions in bytes, as a .zip import does', function (): void {
    // Under the limit in characters, over it in bytes: each "á" takes two.
    Livewire::actingAs(User::factory()->admin()->create())->test(Skills::class)
        ->call('create')
        ->set('form.name', 'acentos')
        ->set('form.title', 'Acentos')
        ->set('form.description', 'x')
        ->set('form.body', str_repeat('á', intdiv(SkillPackageLimits::MAX_BODY_BYTES, 2) + 1))
        ->call('save')
        ->assertHasErrors(['form.body']);
});

it('refuses a reference path outside references/', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(Skills::class)
        ->call('create')
        ->set('form.references', [['path' => 'references/../segredo.md', 'content' => 'x']])
        ->call('save')
        ->assertHasErrors(['form.references.0.path']);
});

it('edits a skill, its references and groups', function (): void {
    $skill = AgentSkill::factory()->create(['name' => 'tom-de-voz']);
    $group = Group::factory()->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Skills::class)
        ->call('edit', $skill->id)
        ->assertSet('form.name', 'tom-de-voz')
        ->call('addReference')
        ->set('form.references.0.path', 'references/exemplos.md')
        ->set('form.references.0.content', 'Olá!')
        ->set('form.group_ids', [$group->id])
        ->call('save')
        ->assertHasNoErrors();

    expect($skill->references()->pluck('path')->all())->toBe(['references/exemplos.md'])
        ->and($skill->groups()->pluck('groups.id')->all())->toBe([$group->id]);
});

it('turns a skill off before deleting it', function (): void {
    $skill = AgentSkill::factory()->create();

    $component = Livewire::actingAs(User::factory()->admin()->create())->test(Skills::class)
        ->call('delete', $skill->id);

    expect($skill->fresh())->not->toBeNull();

    $component->call('toggle', $skill->id)->call('delete', $skill->id);

    expect($skill->fresh())->toBeNull();
});

it('is only reachable by admins', function (): void {
    $this->actingAs(User::factory()->create())->get(route('admin.skills'))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.skills'))->assertOk();
});

it('stops serving skills to an admin demoted while the page is open', function (): void {
    $admin = User::factory()->admin()->create();
    $skill = AgentSkill::factory()->create();
    $component = Livewire::actingAs($admin)->test(Skills::class);

    $admin->update(['is_admin' => false]);

    $component->call('toggle', $skill->id)->assertForbidden();
    expect($skill->fresh()->is_active)->toBeTrue();
});

it('tells the admin in pt-BR why a zip was refused', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(Skills::class)
        ->call('create')
        ->set('package', UploadedFile::fake()->createWithContent('nada.zip', 'not a zip'))
        ->assertHasErrors(['package' => 'Não foi possível abrir o .zip.']);
});
