<?php

declare(strict_types=1);

use App\Enums\MessageStatus;
use App\Models\Message;

it('takes the last update as the end of the answers given so far', function (): void {
    $migration = require database_path('migrations/2026_12_07_160000_add_finished_at_to_messages_table.php');
    $done = Message::factory()->assistant()->create(['status' => MessageStatus::Completed, 'updated_at' => '2026-12-01 10:00:00']);
    $running = Message::factory()->assistant()->create(['status' => MessageStatus::Running]);
    $request = Message::factory()->create(['status' => MessageStatus::Completed]);
    $migration->down();

    $migration->up();

    expect($done->refresh()->finished_at?->toDateTimeString())->toBe('2026-12-01 10:00:00')
        ->and($running->refresh()->finished_at)->toBeNull()
        ->and($request->refresh()->finished_at)->toBeNull();
});
