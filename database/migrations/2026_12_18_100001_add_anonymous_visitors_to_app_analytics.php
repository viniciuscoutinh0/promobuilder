<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ADR 0024: a page view of a public app may come from an anonymous visitor, known only by the
        // hash of a random cookie that is never linked to the rows they write.
        Schema::table('app_page_views', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->change();
            $table->string('visitor', 64)->nullable()->after('user_id');
            $table->index(['project_id', 'visitor', 'viewed_at']);
        });

        Schema::table('app_daily_analytics', function (Blueprint $table): void {
            $table->unsignedInteger('anonymous')->default(0)->after('people');
        });
    }

    public function down(): void
    {
        Schema::table('app_daily_analytics', function (Blueprint $table): void {
            $table->dropColumn('anonymous');
        });

        Schema::table('app_page_views', function (Blueprint $table): void {
            $table->dropIndex(['project_id', 'visitor', 'viewed_at']);
            $table->dropColumn('visitor');
        });
    }
};
