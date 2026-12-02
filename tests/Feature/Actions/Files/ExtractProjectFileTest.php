<?php

declare(strict_types=1);

use App\Actions\Files\ExtractProjectFile;
use App\Enums\FileKind;
use App\Enums\ProjectFileStatus;
use App\Models\ProjectFile;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('local'));

it('keeps the summary and the text of the file and marks it ready', function (): void {
    Storage::disk('local')->put('project-files/1/itens.csv', "item,preço\nCaneta,2.5\n");
    $file = ProjectFile::factory()->processing()->create([
        'name' => 'itens.csv', 'extension' => 'csv', 'kind' => FileKind::Spreadsheet, 'path' => 'project-files/1/itens.csv',
    ]);

    app(ExtractProjectFile::class)->handle($file);

    expect($file->refresh()->status)->toBe(ProjectFileStatus::Ready)
        ->and($file->summary)->toStartWith('Planilha · abas:')
        ->and($file->content)->toContain('| Caneta | 2.5 |');
});

it('marks a file it cannot read as failed, with the reason', function (): void {
    Storage::disk('local')->put('project-files/1/quebrado.docx', 'isto não é um zip');
    $file = ProjectFile::factory()->processing()->create(['path' => 'project-files/1/quebrado.docx']);

    app(ExtractProjectFile::class)->handle($file);

    expect($file->refresh()->status)->toBe(ProjectFileStatus::Failed)
        ->and($file->error)->not->toBeEmpty();
});

it('leaves a file already extracted alone', function (): void {
    $file = ProjectFile::factory()->create(['summary' => 'Documento · antigo']);

    app(ExtractProjectFile::class)->handle($file);

    expect($file->refresh()->summary)->toBe('Documento · antigo');
});
