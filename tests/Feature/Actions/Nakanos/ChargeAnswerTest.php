<?php

declare(strict_types=1);

use App\Actions\Nakanos\ChargeAnswer;
use App\Enums\NakanoTransactionKind;
use App\Models\Message;
use App\Models\NakanoTransaction;
use App\Models\User;
use Laravel\Ai\Responses\Data\TextUsage;

it('charges the person who asked one nakano per thousand tokens, rounded up', function (): void {
    $user = User::factory()->create(['nakanos' => 10]);
    $prompt = Message::factory()->create(['user_id' => $user->id]);
    $answer = Message::factory()->for($prompt->project)->assistant()->create();

    app(ChargeAnswer::class)->handle($prompt, $answer, new TextUsage(1200, 301));

    $transaction = $user->nakanoTransactions()->sole();
    expect($user->refresh()->nakanos)->toBe(8)
        ->and($transaction->amount)->toBe(-2)
        ->and($transaction->kind)->toBe(NakanoTransactionKind::Answer)
        ->and($transaction->message_id)->toBe($answer->id);
});

it('lets the balance go below zero rather than cut an answer short', function (): void {
    $user = User::factory()->create(['nakanos' => 1]);
    $prompt = Message::factory()->create(['user_id' => $user->id]);

    app(ChargeAnswer::class)->handle($prompt, Message::factory()->for($prompt->project)->assistant()->create(), new TextUsage(5000, 0));

    expect($user->refresh()->nakanos)->toBe(-4);
});

it('charges nothing for an answer that spent no tokens, or that nobody asked', function (): void {
    $user = User::factory()->create(['nakanos' => 10]);
    $prompt = Message::factory()->create(['user_id' => $user->id]);
    $answer = Message::factory()->for($prompt->project)->assistant()->create();

    app(ChargeAnswer::class)->handle($prompt, $answer, new TextUsage(0, 0));
    app(ChargeAnswer::class)->handle(Message::factory()->create(['user_id' => null]), $answer, new TextUsage(1000, 0));

    expect($user->refresh()->nakanos)->toBe(10)
        ->and(NakanoTransaction::query()->exists())->toBeFalse();
});

it('charges an answer once, however many times it is called', function (): void {
    $user = User::factory()->create(['nakanos' => 10]);
    $prompt = Message::factory()->create(['user_id' => $user->id]);
    $answer = Message::factory()->for($prompt->project)->assistant()->create();

    app(ChargeAnswer::class)->handle($prompt, $answer, new TextUsage(2000, 0));
    app(ChargeAnswer::class)->handle($prompt, $answer, new TextUsage(2000, 0));

    expect($user->refresh()->nakanos)->toBe(8);
});
