<?php

declare(strict_types=1);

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
