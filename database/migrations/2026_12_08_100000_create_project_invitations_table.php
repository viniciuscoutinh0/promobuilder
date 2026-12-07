<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A project shared with an email that never signed in; it becomes a member at the first login (ADR 0011).
        Schema::create('project_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('role', 20);
            // No foreign key: users would reach this table twice on SQL Server, directly and through
            // projects, which it rejects as multiple cascade paths.
            $table->unsignedBigInteger('invited_by')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'email']);
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_invitations');
    }
};
