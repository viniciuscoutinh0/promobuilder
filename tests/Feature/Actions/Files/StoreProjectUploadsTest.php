<?php

declare(strict_types=1);

use App\Actions\Files\StoreProjectFile;
use App\Actions\Files\StoreProjectUploads;
use App\Jobs\ExtractProjectFileJob;
use App\Models\Project;
use App\Models\ProjectFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Storage::fake('local');
    Queue::fake([ExtractProjectFileJob::class]);
});

it('keeps every file it can and tells why each of the others was refused', function (): void {
    $project = Project::factory()->create();
    file_put_contents($path = sys_get_temp_dir().'/'.uniqid().'.png', 'só texto');

    $stored = app(StoreProjectUploads::class)->handle($project, $project->owner, [
        UploadedFile::fake()->createWithContent('lojas.csv', "loja\nCentro\n"),
        new UploadedFile($path, 'tela.png', null, null, true),
        UploadedFile::fake()->create('antigo.doc', 10),
    ]);

    expect($stored->ids())->toBe([$project->files()->sole()->id])
        ->and($stored->refusals)->toBe([
            'tela.png: o conteúdo não corresponde à extensão do arquivo.',
            'antigo.doc: formato não aceito. Envie Excel, Word, PowerPoint, PDF ou imagens.',
        ]);
});

it('says the project is full when a file does not fit', function (): void {
    config()->set('promobuilder.files.max_project_mb', 1);
    $project = Project::factory()->create();
    ProjectFile::factory()->for($project)->create(['size' => 1024 * 1024 - 10]);

    $stored = app(StoreProjectUploads::class)->handle($project, $project->owner, [UploadedFile::fake()->create('grande.pdf', 1, 'application/pdf')]);

    expect($stored->files)->toBe([])
        ->and($stored->refusals)->toBe(['grande.pdf: o projeto não tem mais espaço para arquivos (limite de 1 MB). Apague algum na aba Arquivos.']);
});

it('asks to try again when another upload to the project holds the lock', function (): void {
    $project = Project::factory()->create();
    // Each faked sleep moves the frozen clock, so the 10 s wait for the lock passes at once.
    $this->freezeTime();
    Sleep::fake();
    Sleep::syncWithCarbon();
    $lock = StoreProjectFile::lock($project);
    $lock->get();

    try {
        $stored = app(StoreProjectUploads::class)->handle($project, $project->owner, [UploadedFile::fake()->createWithContent('lojas.csv', "loja\n")]);
    } finally {
        $lock->release();
    }

    expect($stored->refusals)->toBe(['lojas.csv: outro envio está em andamento neste projeto. Tente de novo em instantes.']);
});
