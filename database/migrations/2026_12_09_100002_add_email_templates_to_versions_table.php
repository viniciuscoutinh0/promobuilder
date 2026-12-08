<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The app's email templates, checked and frozen by the build; the gateway renders from here (ADR 0012).
        Schema::table('versions', function (Blueprint $table): void {
            $table->json('email_templates')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('versions', function (Blueprint $table): void {
            $table->dropColumn('email_templates');
        });
    }
};
