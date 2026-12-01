<?php

declare(strict_types=1);

use App\Actions\Admin\DeleteGroup;
use App\Actions\Admin\SaveGroup;
use App\Models\Group;
use App\Models\User;

it('creates a group with members', function (): void {
    $users = User::factory()->count(2)->create();

    $group = app(SaveGroup::class)->handle(null, 'Comercial', true, $users->pluck('id')->all());

    expect($group->name)->toBe('Comercial')
        ->and($group->can_create_projects)->toBeTrue()
        ->and($group->users()->count())->toBe(2);
});

it('updates a group and replaces its members', function (): void {
    $group = Group::factory()->create();
    $group->users()->attach(User::factory()->create());
    $newMember = User::factory()->create();

    app(SaveGroup::class)->handle($group, 'Financeiro', false, [$newMember->id]);

    expect($group->refresh()->name)->toBe('Financeiro')
        ->and($group->users()->pluck('users.id')->all())->toBe([$newMember->id]);
});

it('deletes a group without deleting its users', function (): void {
    $group = Group::factory()->create();
    $user = User::factory()->create();
    $group->users()->attach($user);

    app(DeleteGroup::class)->handle($group);

    expect(Group::query()->count())->toBe(0)->and($user->fresh())->not->toBeNull();
});
