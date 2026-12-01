<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Thumbs up/down of people on the agent's answers (docs/design.md, 8c). The version an
        // answer produced is found through versions.message_id, not stored again here.
        Schema::create('message_feedback', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            // No action: users -> messages already sets null, a second path from users would be
            // rejected by SQL Server. People are never deleted (Entra ID accounts are deactivated).
            $table->foreignId('user_id')->constrained();
            $table->string('rating', 10);
            $table->string('reason', 30)->nullable();
            $table->string('comment', 1000)->nullable();
            $table->timestamps();

            $table->unique(['message_id', 'user_id']);
            $table->index(['rating', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_feedback');
    }
};
