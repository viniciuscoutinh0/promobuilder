<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who changed production data by hand, and when admins read or copied it (docs/design.md, 6c).
        Schema::create('app_data_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            // Same as messages: projects restrict user deletion, so this is the only path from users.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('environment', 20);
            $table->string('action', 20);
            $table->string('table_name', 64)->nullable();
            $table->unsignedBigInteger('row_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['project_id', 'id']);
        });

        // Size cap of the production database, raised per project by an admin (null: config default).
        Schema::table('projects', function (Blueprint $table): void {
            $table->unsignedInteger('app_db_max_mb')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn('app_db_max_mb');
        });

        Schema::dropIfExists('app_data_audits');
    }
};
