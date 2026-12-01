<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Template a project was created from (docs/design.md, 8f). Projects from before the
        // vitest template stay on 1: their builds run the type check only.
        Schema::table('projects', function (Blueprint $table): void {
            $table->unsignedSmallInteger('template_version')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn('template_version');
        });
    }
};
