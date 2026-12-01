<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Agent interview (docs/design.md, "Entrevista e spec"; ADR 0005): the round of questions an
        // answer asked, and the choices a person sent back in an answers request.
        Schema::table('messages', function (Blueprint $table): void {
            $table->json('questions')->nullable();
            $table->json('answers')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            $table->dropColumn(['questions', 'answers']);
        });
    }
};
