<?php

declare(strict_types=1);

use App\Actions\Chat\EnsureDailyQuota;
use App\Exceptions\Chat\DailyQuotaExceeded;
use App\Models\TokenUsage;
use App\Models\User;

beforeEach(function (): void {
    $this->freezeTime();
});

it('lets a person under their daily limit through', function (): void {
    $user = User::factory()->create(['daily_token_limit' => 100]);
    TokenUsage::factory()->for($user)->create(['input_tokens' => 60, 'output_tokens' => 39]);

    app(EnsureDailyQuota::class)->handle($user);
})->throwsNoExceptions();

it('stops a person who spent their daily limit', function (): void {
    $user = User::factory()->create(['daily_token_limit' => 100]);
    TokenUsage::factory()->for($user)->create(['input_tokens' => 60, 'output_tokens' => 40]);

    app(EnsureDailyQuota::class)->handle($user);
})->throws(DailyQuotaExceeded::class);

it('counts only today\'s usage', function (): void {
    $user = User::factory()->create(['daily_token_limit' => 100]);
    TokenUsage::factory()->for($user)->create(['date' => now()->subDay()->toDateString(), 'input_tokens' => 5000]);

    app(EnsureDailyQuota::class)->handle($user);
})->throwsNoExceptions();

it('uses the default limit for people without their own', function (): void {
    config()->set('promobuilder.default_daily_token_limit', 50);
    $user = User::factory()->create(['daily_token_limit' => null]);
    TokenUsage::factory()->for($user)->create(['input_tokens' => 50]);

    app(EnsureDailyQuota::class)->handle($user);
})->throws(DailyQuotaExceeded::class);
