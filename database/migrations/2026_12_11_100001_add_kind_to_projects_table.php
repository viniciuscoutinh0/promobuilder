<?php

declare(strict_types=1);

use App\Enums\ProjectKind;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            // Every project created before presentations is an app (ADR 0014).
            $table->string('kind', 16)->default(ProjectKind::App->value);
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn('kind');
        });
    }
};
