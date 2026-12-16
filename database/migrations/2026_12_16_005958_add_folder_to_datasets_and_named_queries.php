<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['datasets', 'named_queries'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                // A free-text folder to group sources on the admin pages; null is the root.
                $table->string('folder', 80)->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        foreach (['datasets', 'named_queries'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropIndex(['folder']);
                $table->dropColumn('folder');
            });
        }
    }
};
