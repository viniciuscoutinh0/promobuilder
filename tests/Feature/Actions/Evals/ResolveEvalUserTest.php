<?php

declare(strict_types=1);

use App\Actions\Evals\ResolveEvalUser;
use App\Enums\NakanoTransactionKind;
use App\Models\User;

it('creates the eval account with nakanos for a whole run, recorded as a movement', function (): void {
    $user = app(ResolveEvalUser::class)->handle('evals@promobuilder.test');

    expect($user->nakanos)->toBe(1_000_000_000)
        ->and($user->nakanoTransactions()->sole())
        ->amount->toBe(1_000_000_000)
        ->kind->toBe(NakanoTransactionKind::TopUp);
});

it('fills the balance of an existing eval account back up', function (): void {
    $existing = User::factory()->create(['email' => 'evals@promobuilder.test', 'nakanos' => 2000]);

    $user = app(ResolveEvalUser::class)->handle('evals@promobuilder.test');

    expect($user->id)->toBe($existing->id)
        ->and($user->refresh()->nakanos)->toBe(1_000_000_000);

    app(ResolveEvalUser::class)->handle('evals@promobuilder.test');

    expect($user->nakanoTransactions()->count())->toBe(1);
});
