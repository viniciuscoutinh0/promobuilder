<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The owner turns the app's emails on (ADR 0012).
        Schema::table('projects', function (Blueprint $table): void {
            $table->timestamp('emails_enabled_at')->nullable();
            // No FK: projects already reach users through owner_id and project_members, and SQL Server
            // rejects another cascade path.
            $table->unsignedBigInteger('emails_enabled_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn(['emails_enabled_at', 'emails_enabled_by']);
        });
    }
};
