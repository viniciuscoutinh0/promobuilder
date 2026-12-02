<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catalog skills, registered by an admin (ADR 0008). Platform skills stay files in resources/agent-skills.
        Schema::create('agent_skills', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 64)->unique();
            $table->string('title');
            $table->text('description');
            $table->longText('body');
            $table->boolean('is_active')->default(true)->index();
            // Two foreign keys to users would be two cascade paths on SQL Server.
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->noActionOnDelete();
            $table->timestamps();
        });

        Schema::create('agent_skill_references', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agent_skill_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->longText('content');
            $table->timestamps();

            $table->unique(['agent_skill_id', 'path']);
        });

        Schema::create('agent_skill_group', function (Blueprint $table): void {
            $table->foreignId('agent_skill_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['agent_skill_id', 'group_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_skill_group');
        Schema::dropIfExists('agent_skill_references');
        Schema::dropIfExists('agent_skills');
    }
};
