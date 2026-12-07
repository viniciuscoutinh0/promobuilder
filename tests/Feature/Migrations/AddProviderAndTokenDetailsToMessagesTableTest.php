<?php

declare(strict_types=1);

use App\Enums\AiDriver;
use App\Models\AiProvider;
use App\Models\Message;
use Illuminate\Support\Facades\Schema;

it('marks the answers given so far as run on the imported OpenAI provider', function (): void {
    $migration = require database_path('migrations/2026_12_07_141337_add_provider_and_token_details_to_messages_table.php');
    $answered = Message::factory()->assistant()->create(['model' => 'gpt-6.1-sol']);
    $pending = Message::factory()->assistant()->create(['model' => null]);
    $request = Message::factory()->create();
    $migration->down();
    AiProvider::factory()->anthropic()->create();
    $openAi = AiProvider::factory()->create(['driver' => AiDriver::OpenAi]);

    $migration->up();

    expect(Schema::hasColumns('messages', ['ai_provider_id', 'cache_write_tokens', 'reasoning_tokens']))->toBeTrue()
        ->and($answered->refresh()->ai_provider_id)->toBe($openAi->id)
        ->and($pending->refresh()->ai_provider_id)->toBeNull()
        ->and($request->refresh()->ai_provider_id)->toBeNull();
});
