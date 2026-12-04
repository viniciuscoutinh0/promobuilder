<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Why a failed build failed (App\Enums\BuildFailure), as the builder reports it.
        Schema::table('versions', function (Blueprint $table): void {
            $table->string('build_failure', 32)->nullable()->after('build_log');
        });
    }

    public function down(): void
    {
        Schema::table('versions', function (Blueprint $table): void {
            $table->dropColumn('build_failure');
        });
    }
};
