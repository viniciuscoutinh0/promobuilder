<?php

declare(strict_types=1);

use App\Models\User;
use App\Queries\Admin\UsersForAdminQuery;

it('searches users by name or email, case-insensitively', function (): void {
    $ana = User::factory()->create(['name' => 'Ana Souza', 'email' => 'ana@promofarma.com.br']);
    User::factory()->create(['name' => 'Bruno', 'email' => 'bruno@promofarma.com.br']);

    $byName = app(UsersForAdminQuery::class)->handle('ana');
    $byEmail = app(UsersForAdminQuery::class)->handle('BRUNO@');

    expect($byName->pluck('id')->all())->toBe([$ana->id])
        ->and($byEmail->pluck('name')->all())->toBe(['Bruno']);
});

it('orders users with the same name by id so pages are stable', function (): void {
    $first = User::factory()->create(['name' => 'Maria']);
    $second = User::factory()->create(['name' => 'Maria']);

    expect(app(UsersForAdminQuery::class)->handle('maria')->pluck('id')->all())->toBe([$first->id, $second->id]);
});
