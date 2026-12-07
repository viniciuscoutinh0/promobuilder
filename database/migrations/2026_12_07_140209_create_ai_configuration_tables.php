<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Providers, models and their use, edited in /admin/models (ADR 0009).
        Schema::create('ai_providers', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('driver', 30);
            $table->text('api_key')->nullable();
            $table->string('url')->nullable();
            $table->string('api_version', 30)->nullable();
            $table->boolean('store')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ai_models', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ai_provider_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            // USD per million tokens; null when not known yet, and the cost shows as unknown.
            $table->decimal('input_price', 12, 4)->nullable();
            $table->decimal('cache_read_price', 12, 4)->nullable();
            $table->decimal('cache_write_price', 12, 4)->nullable();
            $table->decimal('output_price', 12, 4)->nullable();
            // No foreign key: users would reach this table twice on SQL Server, directly and through
            // ai_providers, which it rejects as multiple cascade paths.
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['ai_provider_id', 'name']);
        });

        // One row. Deleting a model in use is refused by the app first, and by these keys.
        Schema::create('ai_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('code_model_id')->nullable()->constrained('ai_models');
            $table->foreignId('autofix_model_id')->nullable()->constrained('ai_models');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_settings');
        Schema::dropIfExists('ai_models');
        Schema::dropIfExists('ai_providers');
    }
};
