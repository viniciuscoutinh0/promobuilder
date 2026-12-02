<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_files', function (Blueprint $table): void {
            // ProjectFileByNameQuery and SearchProjectFilesQuery.
            $table->index(['project_id', 'name']);
            $table->index(['project_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('project_files', function (Blueprint $table): void {
            $table->dropIndex(['project_id', 'name']);
            $table->dropIndex(['project_id', 'status']);
        });
    }
};
