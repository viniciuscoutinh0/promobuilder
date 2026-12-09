<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Scheduled deliveries of a published deck by email (ADR 0017).
     */
    public function up(): void
    {
        Schema::create('deck_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            // Whose access the export runs with: who saved the schedule last. Kept when they leave:
            // deliveries then fail until someone saves the schedule again.
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('frequency', 16);
            // 1 (Monday) to 7, for weekly schedules.
            $table->unsignedTinyInteger('weekday')->nullable();
            // 1 to 28, for monthly schedules.
            $table->unsignedTinyInteger('month_day')->nullable();
            // HH:MM in America/Sao_Paulo.
            $table->string('time', 5);
            $table->json('formats');
            $table->timestamp('next_run_at')->index();
            $table->timestamps();
        });

        Schema::create('deck_schedule_users', function (Blueprint $table): void {
            $table->foreignId('deck_schedule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['deck_schedule_id', 'user_id']);
        });

        Schema::create('deck_schedule_groups', function (Blueprint $table): void {
            $table->foreignId('deck_schedule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->primary(['deck_schedule_id', 'group_id']);
        });

        Schema::create('deck_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('deck_schedule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('version_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 16);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('failure')->nullable();
            $table->unsignedInteger('recipients')->default(0);
            // Who already got this delivery: a retry after a partial send skips them.
            $table->json('sent_to')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->index(['deck_schedule_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deck_deliveries');
        Schema::dropIfExists('deck_schedule_groups');
        Schema::dropIfExists('deck_schedule_users');
        Schema::dropIfExists('deck_schedules');
    }
};
