<?php

declare(strict_types=1);

use App\Actions\Chat\FailStaleGenerations;
use App\Enums\MessageStatus;
use App\Models\Message;

usesTemporaryWorkspaces();

it('fails running answers stuck longer than the limit and keeps recent ones', function (): void {
    $stale = Message::factory()->pending()->create(['status' => MessageStatus::Running, 'updated_at' => now()->subMinutes(30)]);
    $recent = Message::factory()->pending()->create(['status' => MessageStatus::Running, 'updated_at' => now()->subMinutes(5)]);
    $done = Message::factory()->assistant()->create(['updated_at' => now()->subHour()]);

    $count = app(FailStaleGenerations::class)->handle(20);

    expect($count)->toBe(1)
        ->and($stale->refresh()->status)->toBe(MessageStatus::Failed)
        ->and($recent->refresh()->status)->toBe(MessageStatus::Running)
        ->and($done->refresh()->status)->toBe(MessageStatus::Completed);
});

it('keeps a queued answer waiting behind other runs, and fails it only once its job is surely lost', function (): void {
    $waiting = Message::factory()->pending()->create(['updated_at' => now()->subMinutes(FailStaleGenerations::DEAD_AFTER_MINUTES + 10)]);
    $lost = Message::factory()->pending()->create(['updated_at' => now()->subMinutes(FailStaleGenerations::LOST_AFTER_MINUTES + 1)]);

    app(FailStaleGenerations::class)->handle();

    expect($waiting->refresh()->status)->toBe(MessageStatus::Pending)
        ->and($lost->refresh()->status)->toBe(MessageStatus::Failed);
});
