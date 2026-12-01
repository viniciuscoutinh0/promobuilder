<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // How an agent answer was spent: model steps (each one sends the whole context again),
        // tool calls and input tokens served from the provider's prompt cache. Null before this
        // was recorded.
        Schema::table('messages', function (Blueprint $table): void {
            $table->unsignedSmallInteger('steps')->nullable();
            $table->unsignedSmallInteger('tool_calls')->nullable();
            $table->unsignedInteger('cached_input_tokens')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            $table->dropColumn(['steps', 'tool_calls', 'cached_input_tokens']);
        });
    }
};
