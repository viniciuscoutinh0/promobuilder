<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catalog skills turned on in a project (ADR 0008).
        Schema::create('project_agent_skill', function (Blueprint $table): void {
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_skill_id')->constrained()->cascadeOnDelete();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->primary(['project_id', 'agent_skill_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_agent_skill');
    }
};
