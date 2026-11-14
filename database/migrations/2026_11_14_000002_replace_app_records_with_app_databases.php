<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // App data moved to one SQLite file per project and environment (storage/app/databases).
        Schema::dropIfExists('app_records');

        // db/migrations of the version, applied to production when it is published.
        Schema::table('versions', function (Blueprint $table): void {
            $table->json('app_migrations')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('versions', function (Blueprint $table): void {
            $table->dropColumn('app_migrations');
        });

        Schema::create('app_records', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('environment', 20);
            $table->string('collection', 64);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('data');
            $table->timestamps();

            $table->index(['project_id', 'environment', 'collection', 'created_at'], 'app_records_collection_created_index');
            $table->index(['project_id', 'environment', 'collection', 'updated_at'], 'app_records_collection_updated_index');
            $table->index(['project_id', 'environment', 'collection', 'owner_id'], 'app_records_collection_owner_index');
        });
    }
};
