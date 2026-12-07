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

it('tells the person how to get more', function (): void {
    expect(NakanosExhausted::for(User::factory()->make(['id' => 7, 'nakanos' => 0]))->notice())
        ->toBe('Seus nakanos acabaram. Peça mais a um admin.');
});
