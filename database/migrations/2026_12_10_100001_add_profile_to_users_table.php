<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The person's profile, copied from Entra on every login and handed to the apps (ADR 0013).
        Schema::table('users', function (Blueprint $table): void {
            $table->string('department')->nullable();
            $table->string('job_title')->nullable();
            $table->string('office_location')->nullable();
            $table->string('manager_email')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['department', 'job_title', 'office_location', 'manager_email']);
        });
    }
};
