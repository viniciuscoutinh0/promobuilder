<?php

declare(strict_types=1);

use App\Actions\Admin\UpdateUserAccess;
use App\Exceptions\Admin\ActorIsNotAdmin;
use App\Exceptions\Admin\CannotRemoveOwnAdmin;
use App\Models\Group;
use App\Models\User;

it('updates permissions, quota and groups of a user', function (): void {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();
    $groups = Group::factory()->count(2)->create();

    app(UpdateUserAccess::class)->handle($user, $admin, isAdmin: false, canCreateProjects: true, dailyTokenLimit: 500000, groupIds: $groups->pluck('id')->all());

    $user->refresh();
    expect($user->can_create_projects)->toBeTrue()
        ->and($user->daily_token_limit)->toBe(500000)
        ->and($user->groups()->pluck('groups.id')->sort()->values()->all())->toBe($groups->pluck('id')->sort()->values()->all());
});

it('keeps admins from removing their own admin role', function (): void {
    $admin = User::factory()->admin()->create();

    expect(fn () => app(UpdateUserAccess::class)->handle($admin, $admin, isAdmin: false, canCreateProjects: true, dailyTokenLimit: null, groupIds: []))
        ->toThrow(CannotRemoveOwnAdmin::class);
});

it('refuses changes from an admin who lost the role meanwhile', function (): void {
    $staleAdmin = User::factory()->admin()->create();
    User::query()->whereKey($staleAdmin->id)->update(['is_admin' => false]);

    expect(fn () => app(UpdateUserAccess::class)->handle(User::factory()->create(), $staleAdmin, isAdmin: true, canCreateProjects: true, dailyTokenLimit: null, groupIds: []))
        ->toThrow(ActorIsNotAdmin::class);
});
