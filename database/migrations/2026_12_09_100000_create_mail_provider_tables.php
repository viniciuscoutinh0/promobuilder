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
        // Accounts the apps' emails go out through, edited in /admin/emails (ADR 0012).
        Schema::create('mail_providers', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('driver', 20);
            $table->string('host')->nullable();
            $table->unsignedInteger('port')->nullable();
            $table->string('username')->nullable();
            $table->string('access_key_id')->nullable();
            $table->string('region', 30)->nullable();
            // The SMTP password, the Resend key or the SES secret access key.
            $table->text('secret')->nullable();
            $table->string('from_address');
            $table->timestamp('tested_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // One row, created here. Deleting the provider in use is refused by the app first, and by this key.
        Schema::create('mail_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mail_provider_id')->nullable()->constrained('mail_providers');
            $table->json('extra_domains')->nullable();
            $table->unsignedInteger('daily_limit')->default(500);
            $table->unsignedInteger('per_minute_limit')->default(10);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('mail_settings')->insert(['extra_domains' => '[]', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_settings');
        Schema::dropIfExists('mail_providers');
    }
};
