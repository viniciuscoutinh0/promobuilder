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
            $table->string('kind', 20)->default('prompt');
            $table->unsignedTinyInteger('autofix_attempt')->nullable();
        });

        Schema::table('versions', function (Blueprint $table): void {
            $table->unsignedTinyInteger('autofix_attempt')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('versions', function (Blueprint $table): void {
            $table->dropColumn('autofix_attempt');
        });

        Schema::table('messages', function (Blueprint $table): void {
            $table->dropColumn(['kind', 'autofix_attempt']);
        });
    }
};
