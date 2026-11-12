<?php

declare(strict_types=1);

use App\Models\TokenUsage;
use App\Models\User;
use App\Queries\Admin\UsersForAdminQuery;

it('searches users by name or email, case-insensitively, with today\'s token usage', function (): void {
    $ana = User::factory()->create(['name' => 'Ana Souza', 'email' => 'ana@promofarma.com.br']);
    User::factory()->create(['name' => 'Bruno', 'email' => 'bruno@promofarma.com.br']);
    TokenUsage::factory()->for($ana)->create(['input_tokens' => 100, 'output_tokens' => 20]);

    $byName = app(UsersForAdminQuery::class)->handle('ana');
    $byEmail = app(UsersForAdminQuery::class)->handle('BRUNO@');

    expect($byName->pluck('id')->all())->toBe([$ana->id])
        ->and((int) $byName->first()->tokens_today)->toBe(120)
        ->and($byEmail->pluck('name')->all())->toBe(['Bruno']);
});
