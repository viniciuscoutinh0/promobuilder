<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Internal SQL Server databases the generated apps may read, curated by admins (docs/design.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('db_connections', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('driver', 20);
            $table->string('host');
            $table->unsignedInteger('port')->nullable();
            $table->string('database');
            $table->string('username')->nullable();
            // Encrypted by the model cast; never sent to the browser or the model.
            $table->text('password')->nullable();
            $table->boolean('encrypt')->default(true);
            $table->boolean('trust_server_certificate')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('datasets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('db_connection_id')->constrained()->restrictOnDelete();
            $table->string('name', 64)->unique();
            $table->string('label');
            $table->text('description')->nullable();
            // Table or view, optionally schema-qualified (dbo.Produtos).
            $table->string('source', 256);
            // Exposed columns: [{"name": "...", "type": "string|integer|decimal|boolean|date|datetime"}].
            $table->json('columns');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('named_queries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('db_connection_id')->constrained()->restrictOnDelete();
            $table->string('name', 64)->unique();
            $table->string('label');
            $table->text('description')->nullable();
            $table->text('sql');
            // [{"name": "loja", "type": "integer", "required": true}]
            $table->json('parameters');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('project_data_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            // Dataset or named query (morph alias); no FK so a source can be retired without losing history.
            $table->string('grantable_type', 30);
            $table->unsignedBigInteger('grantable_id');
            $table->string('status', 20);
            $table->text('reason')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('decided_by')->nullable()->index();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'grantable_type', 'grantable_id'], 'project_data_grants_unique');
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_data_grants');
        Schema::dropIfExists('named_queries');
        Schema::dropIfExists('datasets');
        Schema::dropIfExists('db_connections');
    }
};
