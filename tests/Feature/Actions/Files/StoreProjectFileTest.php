<?php

declare(strict_types=1);

use App\Actions\Files\StoreProjectFile;
use App\Enums\FileKind;
use App\Enums\ProjectFileStatus;
use App\Exceptions\Files\FileContentMismatch;
use App\Exceptions\Files\FileTypeNotAllowed;
use App\Exceptions\Files\ProjectFilesBusy;
use App\Exceptions\Files\ProjectStorageFull;
use App\Jobs\ExtractProjectFileJob;
use App\Models\Project;
use App\Models\ProjectFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Storage::fake('local');
    Queue::fake([ExtractProjectFileJob::class]);
    $this->project = Project::factory()->create();
});

it('keeps the original outside the project code and records it', function (): void {
    $file = app(StoreProjectFile::class)->handle($this->project, $this->project->owner, UploadedFile::fake()->create('Metas da Loja.xlsx', 12));

    expect($file->name)->toBe('Metas da Loja.xlsx')
        ->and($file->kind)->toBe(FileKind::Spreadsheet)
        ->and($file->extension)->toBe('xlsx')
        ->and($file->uploaded_by)->toBe($this->project->owner_id)
        ->and($file->size)->toBe(12 * 1024)
        ->and($file->path)->toStartWith("project-files/{$this->project->id}/")
        ->and($file->status)->toBe(ProjectFileStatus::Processing);
    Storage::disk('local')->assertExists($file->path);
    Queue::assertPushed(ExtractProjectFileJob::class, fn (ExtractProjectFileJob $job): bool => $job->fileId === $file->id);
});

it('refuses a type the platform does not read', function (): void {
    app(StoreProjectFile::class)->handle($this->project, $this->project->owner, UploadedFile::fake()->create('antigo.doc', 10));
})->throws(FileTypeNotAllowed::class);

it('refuses a file that does not fit in the project storage', function (): void {
    config()->set('promobuilder.files.max_project_mb', 1);
    ProjectFile::factory()->for($this->project)->create(['size' => 1024 * 1024 - 10]);

    expect(fn () => app(StoreProjectFile::class)->handle($this->project, $this->project->owner, UploadedFile::fake()->create('grande.pdf', 1, 'application/pdf')))
        ->toThrow(ProjectStorageFull::class);
    expect($this->project->files()->count())->toBe(1);
});

it('refuses a file whose contents are not what its extension says', function (): void {
    // A real upload: its MIME type comes from the bytes (fake uploads report it from the name).
    file_put_contents($path = sys_get_temp_dir().'/'.uniqid().'.png', 'só texto, não uma imagem');
    $text = new UploadedFile($path, 'tela.png', null, null, true);

    expect(fn () => app(StoreProjectFile::class)->handle($this->project, $this->project->owner, $text))
        ->toThrow(FileContentMismatch::class);
    expect($this->project->files()->count())->toBe(0);
});

it('gives up with a domain error when another upload to the project holds the lock', function (): void {
    // Each faked sleep moves the frozen clock, so the 10 s wait for the lock passes at once.
    $this->freezeTime();
    Sleep::fake();
    Sleep::syncWithCarbon();
    $lock = Cache::lock("project-files:{$this->project->id}", 30);
    $lock->get();

    try {
        expect(fn () => app(StoreProjectFile::class)->handle($this->project, $this->project->owner, UploadedFile::fake()->createWithContent('lojas.csv', "loja\n")))
            ->toThrow(ProjectFilesBusy::class);
    } finally {
        $lock->release();
    }

    expect($this->project->files()->count())->toBe(0);
});
