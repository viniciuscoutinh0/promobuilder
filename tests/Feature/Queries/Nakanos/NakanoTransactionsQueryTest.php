<?php

declare(strict_types=1);

use App\Models\Message;
use App\Models\NakanoTransaction;
use App\Models\User;
use App\Queries\Nakanos\NakanoTransactionsQuery;

it('lists the movements newest first, of everyone or of one person', function (): void {
    $ana = User::factory()->create();
    $bruno = User::factory()->create();
    $old = NakanoTransaction::factory()->for($ana)->create(['created_at' => now()->subDay()]);
    $new = NakanoTransaction::factory()->for($bruno)->create();
    $anaNew = NakanoTransaction::factory()->for($ana)->create();

    expect(app(NakanoTransactionsQuery::class)->handle()->pluck('id')->all())->toBe([$anaNew->id, $new->id, $old->id])
        ->and(app(NakanoTransactionsQuery::class)->handle($ana->id)->pluck('id')->all())->toBe([$anaNew->id, $old->id]);
});

it('names the project of a movement after the project is deleted', function (): void {
    $answer = Message::factory()->assistant()->create();
    NakanoTransaction::factory()->create(['message_id' => $answer->id]);
    $answer->project->delete();

    expect(app(NakanoTransactionsQuery::class)->handle()->sole()->message->project->name)->toBe($answer->project->name);
});
