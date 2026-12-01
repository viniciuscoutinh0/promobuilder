<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Planning mode (docs/design.md, "Entrevista e spec"): set on a request and on the agent's
        // answer to it. Answers to a round inherit it from the round.
        Schema::table('messages', function (Blueprint $table): void {
            $table->boolean('plan_mode')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            $table->dropColumn('plan_mode');
        });
    }
};
