<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every email an app asked to send, without its body (ADR 0012).
        Schema::create('email_sends', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('environment', 20);
            // No FK: versions already cascade from projects, a second path SQL Server rejects.
            $table->unsignedBigInteger('version_id')->nullable();
            // Projects restrict user deletion, so this is the only cascade path from users.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('template', 100);
            $table->json('recipients');
            $table->string('reply_to')->nullable();
            $table->json('attachments')->nullable();
            $table->string('status', 20);
            $table->string('provider_message_id')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'created_at']);
            $table->index(['status', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_sends');
    }
};
