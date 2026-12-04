<?php

declare(strict_types=1);

use App\Actions\Files\ExtractProjectFile;
use App\Enums\FileKind;
use App\Enums\ProjectFileStatus;
use App\Jobs\ExtractProjectFileJob;
use App\Models\ProjectFile;
use Illuminate\Support\Facades\Storage;

it('extracts the file it was given, and does nothing for a deleted one', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('project-files/1/a.csv', "a\n1\n");
    $file = ProjectFile::factory()->processing()->create(['extension' => 'csv', 'kind' => FileKind::Spreadsheet, 'path' => 'project-files/1/a.csv']);

    (new ExtractProjectFileJob($file->id))->handle(app(ExtractProjectFile::class));
    (new ExtractProjectFileJob(999))->handle(app(ExtractProjectFile::class));

    expect($file->refresh()->status)->toBe(ProjectFileStatus::Ready);
});

it('marks a file still processing as failed when the job gives up', function (): void {
    $file = ProjectFile::factory()->processing()->create();

    (new ExtractProjectFileJob($file->id))->failed(new RuntimeException('timeout'));

    expect($file->refresh()->status)->toBe(ProjectFileStatus::Failed);
});
