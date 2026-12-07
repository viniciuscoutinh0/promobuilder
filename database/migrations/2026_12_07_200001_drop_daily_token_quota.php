<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Nakanos replace the daily token quota (ADR 0010); the tokens of each answer stay on messages.
    public function up(): void
    {
        Schema::dropIfExists('token_usages');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('daily_token_limit');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedInteger('daily_token_limit')->nullable();
        });
        Schema::create('token_usages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedBigInteger('input_tokens')->default(0);
            $table->unsignedBigInteger('output_tokens')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'date']);
        });
    }
};
