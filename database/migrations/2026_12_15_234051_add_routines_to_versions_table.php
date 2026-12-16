<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The app's routines, checked and frozen by the build; the scheduler runs them from here (ADR 0022).
        Schema::table('versions', function (Blueprint $table): void {
            $table->json('routines')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('versions', function (Blueprint $table): void {
            $table->dropColumn('routines');
        });
    }
};
