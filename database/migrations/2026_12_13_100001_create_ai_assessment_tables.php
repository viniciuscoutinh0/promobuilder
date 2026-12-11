<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('level')->nullable();
            $table->string('interest')->nullable();
            $table->text('reason')->nullable();
            // Videos the searches of this assessment returned: the only ones it may recommend.
            $table->json('found_videos')->nullable();
            $table->json('videos')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'finished_at']);
        });

        Schema::create('ai_assessment_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ai_assessment_id')->constrained()->cascadeOnDelete();
            $table->string('role');
            $table->string('status');
            $table->text('content');
            $table->timestamps();
        });

        Schema::table('ai_settings', function (Blueprint $table): void {
            $table->foreignId('onboarding_model_id')->nullable()->constrained('ai_models');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dateTime('ai_callout_dismissed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('ai_callout_dismissed_at');
        });

        Schema::table('ai_settings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('onboarding_model_id');
        });

        Schema::dropIfExists('ai_assessment_messages');
        Schema::dropIfExists('ai_assessments');
    }
};
