<?php

declare(strict_types=1);

use App\Actions\Files\StoreProjectUploads;
use App\Jobs\ExtractProjectFileJob;
use App\Models\Project;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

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
