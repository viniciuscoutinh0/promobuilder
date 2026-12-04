<?php

declare(strict_types=1);

use App\Enums\FileType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A project file's kind follows from its extension (ProjectFile::kind()), so it is no longer stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_files', function (Blueprint $table): void {
            $table->dropColumn('kind');
        });
    }

    public function down(): void
    {
        Schema::table('project_files', function (Blueprint $table): void {
            $table->string('kind', 16)->nullable();
        });

        foreach (FileType::cases() as $type) {
            DB::table('project_files')->where('extension', $type->value)->update(['kind' => $type->kind()->value]);
        }

        Schema::table('project_files', function (Blueprint $table): void {
            $table->string('kind', 16)->nullable(false)->change();
        });
    }
};
