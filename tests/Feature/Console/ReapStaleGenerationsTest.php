<?php

declare(strict_types=1);

use App\Enums\MessageStatus;
use App\Models\Message;

it('fails stale answers', function (): void {
    config()->set('promobuilder.workspaces_path', sys_get_temp_dir().'/promobuilder-missing-'.uniqid());
    $stale = Message::factory()->pending()->create(['updated_at' => now()->subHour()]);

    $this->artisan('promobuilder:reap-stale-generations --minutes=20')->assertSuccessful();

    expect($stale->refresh()->status)->toBe(MessageStatus::Failed);
});

it('rejects a non-positive age', function (): void {
    $this->artisan('promobuilder:reap-stale-generations --minutes=0')->assertFailed();
});
