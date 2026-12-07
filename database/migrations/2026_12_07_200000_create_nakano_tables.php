<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const int INITIAL_NAKANOS = 2000;

    public function up(): void
    {
        // A person's balance; it may go below zero, since an answer is never cut short (ADR 0010).
        Schema::table('users', function (Blueprint $table): void {
            $table->integer('nakanos')->default(0);
        });

        Schema::create('nakano_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->integer('amount');
            $table->string('kind', 20);
            // No foreign keys: users would reach this table twice on SQL Server, directly and through
            // messages, which it rejects as multiple cascade paths.
            $table->unsignedBigInteger('message_id')->nullable()->index();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('reason')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('nakano_settings', function (Blueprint $table): void {
            $table->id();
            $table->integer('initial_nakanos');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();
        DB::table('nakano_settings')->insert(['initial_nakanos' => self::INITIAL_NAKANOS, 'created_at' => $now, 'updated_at' => $now]);

        // Everyone already here starts with the initial balance, as a new person would.
        DB::table('users')->update(['nakanos' => self::INITIAL_NAKANOS]);
        DB::table('nakano_transactions')->insertUsing(
            ['user_id', 'amount', 'kind', 'created_at', 'updated_at'],
            DB::table('users')->select('id', DB::raw(self::INITIAL_NAKANOS), DB::raw("'initial'"), DB::raw('?'), DB::raw('?'))->addBinding([$now, $now], 'select'),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('nakano_settings');
        Schema::dropIfExists('nakano_transactions');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('nakanos');
        });
    }
};
