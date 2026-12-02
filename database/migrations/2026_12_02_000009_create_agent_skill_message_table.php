<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catalog skills an answer followed, tagged on its request (ADR 0008). A real table, not the
        // request's json column, so the feedback page can filter by skill in SQL on both drivers.
        Schema::create('agent_skill_message', function (Blueprint $table): void {
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_skill_id')->constrained()->cascadeOnDelete();

            $table->primary(['message_id', 'agent_skill_id']);
            $table->index('agent_skill_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_skill_message');
    }
};
