<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per route a person opened in a published app (docs/design.md, "Análises"): kept 90 days.
        Schema::create('app_page_views', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // The person's department when they opened the page, so a later move does not rewrite the past.
            $table->string('department')->nullable();
            $table->string('path');
            // The day in São Paulo, so the chart groups without time-zone math in SQL.
            $table->date('day');
            $table->boolean('starts_visit');
            $table->dateTime('viewed_at');

            $table->index(['project_id', 'day']);
            $table->index(['project_id', 'user_id', 'viewed_at']);
        });

        // What the 90 days of page views leave behind when they are pruned.
        Schema::create('app_daily_analytics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('visits');
            $table->unsignedInteger('people');
            $table->unsignedInteger('page_views');

            $table->unique(['project_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_daily_analytics');
        Schema::dropIfExists('app_page_views');
    }
};
