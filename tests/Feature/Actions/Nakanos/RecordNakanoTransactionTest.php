<?php

declare(strict_types=1);

use App\Actions\Nakanos\RecordNakanoTransaction;
use App\Enums\NakanoTransactionKind;
use App\Models\User;

it('records the movement and moves the balance by it', function (): void {
    $user = User::factory()->create(['nakanos' => 100]);
    $admin = User::factory()->admin()->create();

    app(RecordNakanoTransaction::class)->handle($user, 50, NakanoTransactionKind::TopUp, createdBy: $admin, reason: 'Projeto do trimestre');
    app(RecordNakanoTransaction::class)->handle($user, -30, NakanoTransactionKind::Answer);

    expect($user->nakanos)->toBe(120)
        ->and($user->refresh()->nakanos)->toBe(120)
        ->and($user->nakanoTransactions()->orderBy('id')->get(['amount', 'kind', 'created_by', 'reason'])->toArray())->toBe([
            ['amount' => 50, 'kind' => 'top_up', 'created_by' => $admin->id, 'reason' => 'Projeto do trimestre'],
            ['amount' => -30, 'kind' => 'answer', 'created_by' => null, 'reason' => null],
        ]);
});
