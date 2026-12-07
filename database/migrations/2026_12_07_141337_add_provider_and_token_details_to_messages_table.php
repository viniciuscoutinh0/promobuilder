<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            // The provider an answer ran on, for its price (ADR 0009). No foreign key: a deleted
            // provider leaves its answers with an unknown cost, and messages already has two cascade paths.
            $table->unsignedBigInteger('ai_provider_id')->nullable()->index();
            $table->unsignedInteger('cache_write_tokens')->nullable();
            $table->unsignedInteger('reasoning_tokens')->nullable();
        });

        // Every answer so far ran on OpenAI, which the configuration import created first.
        $openAi = DB::table('ai_providers')->where('driver', 'openai')->orderBy('id')->value('id');

        if ($openAi !== null) {
            DB::table('messages')->where('role', 'assistant')->whereNotNull('model')->update(['ai_provider_id' => $openAi]);
        }
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            $table->dropIndex(['ai_provider_id']);
            $table->dropColumn(['ai_provider_id', 'cache_write_tokens', 'reasoning_tokens']);
        });
    }
};
