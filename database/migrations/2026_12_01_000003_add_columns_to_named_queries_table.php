<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Columns the query returns, described by the database when it is saved, so the agent
        // types its rows like a dataset's: [{"name": "loja", "type": "integer"}]. Null when the
        // database could not describe it.
        Schema::table('named_queries', function (Blueprint $table): void {
            $table->json('columns')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('named_queries', function (Blueprint $table): void {
            $table->dropColumn('columns');
        });
    }
};
