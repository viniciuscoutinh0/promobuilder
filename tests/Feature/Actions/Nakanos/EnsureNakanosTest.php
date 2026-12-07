<?php

declare(strict_types=1);

use App\Actions\Nakanos\EnsureNakanos;
use App\Exceptions\Chat\NakanosExhausted;
use App\Models\User;

it('lets a person with nakanos through', function (): void {
    app(EnsureNakanos::class)->handle(User::factory()->create(['nakanos' => 1]));
})->throwsNoExceptions();

it('stops a person without nakanos, also below zero', function (int $nakanos): void {
    app(EnsureNakanos::class)->handle(User::factory()->create(['nakanos' => $nakanos]));
})->with([0, -5])->throws(NakanosExhausted::class);
