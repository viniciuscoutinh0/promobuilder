<?php

declare(strict_types=1);

use App\Actions\Files\DeleteProjectFile;
use App\Models\ProjectFile;
use Illuminate\Support\Facades\Storage;

it('removes the original and its record', function (): void {
    Storage::fake('local');
    $file = ProjectFile::factory()->create(['path' => 'project-files/1/a.docx']);
    Storage::disk('local')->put($file->path, 'conteúdo');

    app(DeleteProjectFile::class)->handle($file);

    Storage::disk('local')->assertMissing('project-files/1/a.docx');
    expect(ProjectFile::query()->count())->toBe(0);
});
