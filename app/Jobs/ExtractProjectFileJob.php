<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Files\ExtractProjectFile;
use App\Enums\ProjectFileStatus;
use App\Models\ProjectFile;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Extracts the text of an uploaded project file in the background (docs/design.md, "Arquivos do projeto").
 */
final class ExtractProjectFileJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public readonly int $fileId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(ExtractProjectFile $action): void
    {
        $file = ProjectFile::query()->find($this->fileId);

        if ($file !== null) {
            $action->handle($file);
        }
    }

    public function failed(Throwable $exception): void
    {
        ProjectFile::query()->whereKey($this->fileId)->where('status', ProjectFileStatus::Processing->value)
            ->update(['status' => ProjectFileStatus::Failed->value, 'error' => 'A leitura do arquivo demorou demais ou falhou.']);
    }
}
