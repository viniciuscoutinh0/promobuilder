<?php

declare(strict_types=1);

use App\Actions\Chat\FailStaleGenerations;
use App\Enums\MessageStatus;
use App\Models\Message;

it('fails answers stuck longer than the limit and keeps recent ones', function (): void {
    config()->set('promobuilder.workspaces_path', sys_get_temp_dir().'/promobuilder-missing-'.uniqid());
    $stale = Message::factory()->pending()->create(['status' => MessageStatus::Running, 'updated_at' => now()->subMinutes(30)]);
    $recent = Message::factory()->pending()->create(['updated_at' => now()->subMinutes(5)]);
    $done = Message::factory()->assistant()->create(['updated_at' => now()->subHour()]);

    $count = app(FailStaleGenerations::class)->handle(20);

    expect($count)->toBe(1)
        ->and($stale->refresh()->status)->toBe(MessageStatus::Failed)
        ->and($recent->refresh()->status)->toBe(MessageStatus::Pending)
        ->and($done->refresh()->status)->toBe(MessageStatus::Completed);
});
