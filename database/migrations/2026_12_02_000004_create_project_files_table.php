<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Files people upload to a project (docs/design.md, "Arquivos do projeto"). The original lives
        // on disk outside the project's git; the extracted text is what the agent reads.
        Schema::create('project_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('extension', 10);
            $table->string('kind', 16);
            $table->unsignedBigInteger('size');
            $table->string('path');
            $table->string('status', 16);
            $table->string('summary')->nullable();
            $table->longText('content')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'created_at']);
        });

        Schema::table('messages', function (Blueprint $table): void {
            // Ids of the project files attached to a request.
            $table->json('attachments')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            $table->dropColumn('attachments');
        });

        Schema::dropIfExists('project_files');
    }
};
