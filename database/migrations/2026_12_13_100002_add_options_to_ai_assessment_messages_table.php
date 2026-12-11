<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_assessment_messages', function (Blueprint $table): void {
            // The answers an agent question offers; the person may also write their own.
            $table->json('options')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_assessment_messages', function (Blueprint $table): void {
            $table->dropColumn('options');
        });
    }
};
