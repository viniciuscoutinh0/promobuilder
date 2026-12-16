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
        // The admin's folders for datasets and named queries, so a folder exists before anything is in it.
        Schema::create('source_folders', function (Blueprint $table): void {
            $table->id();
            $table->string('kind');
            $table->string('name', 80);
            $table->timestamps();
            $table->unique(['kind', 'name']);
        });

        foreach (['dataset' => 'datasets', 'named_query' => 'named_queries'] as $kind => $sources) {
            DB::table($sources)->whereNotNull('folder')->distinct()->pluck('folder')
                ->each(fn (string $name) => DB::table('source_folders')->insert(['kind' => $kind, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('source_folders');
    }
};
