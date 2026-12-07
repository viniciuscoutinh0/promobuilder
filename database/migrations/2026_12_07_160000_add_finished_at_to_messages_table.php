<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            // When an answer reached its final status: updated_at moves on later writes (a superseded
            // spec draft, a cancelled round of questions).
            $table->timestamp('finished_at')->nullable();
        });

        // The best known end of the answers given so far.
        DB::table('messages')
            ->where('role', 'assistant')
            ->whereIn('status', ['completed', 'failed', 'cancelled'])
            ->update(['finished_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            $table->dropColumn('finished_at');
        });
    }
};
