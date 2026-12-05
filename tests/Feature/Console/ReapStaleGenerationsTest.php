<?php

declare(strict_types=1);

use App\Enums\MessageStatus;
use App\Models\Message;

usesTemporaryWorkspaces();

it('fails stale answers', function (): void {
    $stale = Message::factory()->pending()->create(['status' => MessageStatus::Running, 'updated_at' => now()->subHour()]);

    $this->artisan('promobuilder:reap-stale-generations')->assertSuccessful();

    expect($stale->refresh()->status)->toBe(MessageStatus::Failed);
});

it('rejects a non-positive age', function (): void {
    $this->artisan('promobuilder:reap-stale-generations --minutes=0')->assertFailed();
});
