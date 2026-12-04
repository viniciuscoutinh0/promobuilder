<?php

declare(strict_types=1);

use App\Actions\Chat\RecordTokenUsage;
use App\Models\TokenUsage;
use App\Models\User;

beforeEach(function (): void {
    $this->freezeTime();
});

it('creates today\'s usage row and adds to it on later calls', function (): void {
    $user = User::factory()->create();

    app(RecordTokenUsage::class)->handle($user->id, 100, 10);
    app(RecordTokenUsage::class)->handle($user->id, 50, 5);

    $usage = TokenUsage::query()->where('user_id', $user->id)->sole();
    expect($usage->input_tokens)->toBe(150)->and($usage->output_tokens)->toBe(15);
});

it('keeps each day in its own row', function (): void {
    $user = User::factory()->create();
    TokenUsage::factory()->for($user)->create(['date' => now()->subDay()->toDateString(), 'input_tokens' => 7]);

    app(RecordTokenUsage::class)->handle($user->id, 100, 10);

    expect(TokenUsage::query()->where('user_id', $user->id)->count())->toBe(2);
});
