<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table): void {
            $table->id();
            // Lowercase ULID used as the preview subdomain ({public_id}.preview...).
            $table->string('public_id', 26)->unique();
            // Restrict, not cascade: users -> project_members already cascades, and SQL Server
            // rejects a second cascade path (users -> projects -> project_members).
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('knowledge')->nullable();
            // No FK: versions already cascade from projects; a constraint back would form a cycle on SQL Server.
            $table->unsignedBigInteger('current_version_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('project_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->timestamps();

            $table->unique(['project_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_members');
        Schema::dropIfExists('projects');
    }
};
