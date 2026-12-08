<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Roles the apps give to emails or groups, apart per environment (ADR 0013).
        Schema::create('app_role_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('environment', 20);
            $table->string('role', 40);
            // One holder: an email of the company (valid before the person ever signs in) or a group.
            $table->string('email')->nullable();
            $table->foreignId('group_id')->nullable()->constrained()->cascadeOnDelete();
            // Values the role is limited to, as canonical JSON ({"setor":"Compras"}); null for the whole table.
            $table->string('scope', 255)->nullable();
            // No FK: users already reach projects through owner_id and project_members, and SQL Server
            // rejects another cascade path.
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'environment']);
            // A holder gets a role once per scope; NULL counts as equal on SQL Server, so email-only and group-only rows collide as meant.
            $table->unique(['project_id', 'environment', 'role', 'email', 'group_id', 'scope']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_role_assignments');
    }
};
