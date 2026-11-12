<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('entra_object_id', 64)->nullable()->unique();
            $table->boolean('is_admin')->default(false);
            $table->boolean('can_create_projects')->default(false);
            $table->unsignedInteger('daily_token_limit')->nullable();
            $table->string('password')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['entra_object_id']);
            $table->dropColumn(['entra_object_id', 'is_admin', 'can_create_projects', 'daily_token_limit']);
            $table->string('password')->nullable(false)->change();
        });
    }
};
