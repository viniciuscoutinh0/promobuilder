<?php

declare(strict_types=1);

use App\Livewire\Admin\Groups;
use App\Models\Group;
use App\Models\User;
use Livewire\Livewire;

it('creates, edits and deletes groups', function (): void {
    $member = User::factory()->create();

    $component = Livewire::actingAs(User::factory()->admin()->create())->test(Groups::class)
        ->call('create')
        ->set('form.name', 'Comercial')
        ->set('form.can_create_projects', true)
        ->set('form.user_ids', [$member->id])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Comercial');

    $group = Group::query()->sole();
    expect($group->users()->pluck('users.id')->all())->toBe([$member->id]);

    $component->call('edit', $group->id)->set('form.name', 'Vendas')->call('save')->assertSee('Vendas');
    $component->call('delete', $group->id);

    expect(Group::query()->count())->toBe(0);
});

it('requires a unique name', function (): void {
    Group::factory()->create(['name' => 'Comercial']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Groups::class)
        ->call('create')
        ->set('form.name', 'Comercial')
        ->call('save')
        ->assertHasErrors(['form.name' => 'unique']);
});

it('is only reachable by admins', function (): void {
    $this->actingAs(User::factory()->create())->get(route('admin.groups'))->assertForbidden();
});

it('stops serving groups to an admin demoted while the page is open', function (): void {
    $admin = User::factory()->admin()->create();
    $component = Livewire::actingAs($admin)->test(Groups::class);

    $admin->update(['is_admin' => false]);

    $component->call('create')->assertForbidden();
});
