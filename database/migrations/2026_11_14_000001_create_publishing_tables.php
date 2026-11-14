<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            // No FK, same reason as current_version_id: versions already cascade from projects.
            $table->unsignedBigInteger('published_version_id')->nullable()->index();
            $table->string('app_access', 20)->default('restricted');
        });

        // History of what production served: version_id null means the app was taken offline.
        Schema::create('deployments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('version_id')->nullable()->index();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'id']);
        });

        // Who may open the published app when app_access is "restricted", besides owner and editors.
        Schema::create('project_app_users', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'user_id']);
        });

        Schema::create('project_app_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'group_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_app_groups');
        Schema::dropIfExists('project_app_users');
        Schema::dropIfExists('deployments');

        Schema::table('projects', function (Blueprint $table): void {
            $table->dropIndex(['published_version_id']);
            $table->dropColumn(['published_version_id', 'app_access']);
        });
    }
};
