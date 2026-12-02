<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            // The SPEC.md a planning answer wrote, kept here until approved (ADR 0006).
            $table->longText('spec_draft')->nullable();
            $table->string('spec_state', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            $table->dropColumn(['spec_draft', 'spec_state']);
        });
    }
};
