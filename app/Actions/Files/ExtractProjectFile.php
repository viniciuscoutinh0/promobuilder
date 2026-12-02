<?php

declare(strict_types=1);

namespace App\Actions\Files;

use App\Enums\ProjectFileStatus;
use App\Models\ProjectFile;
use App\Services\Files\FileTextExtractor;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Extracts the text of a project file for the agent (ADR 0007). A file that cannot be read is marked
 * failed with the reason, so the person sees it and removes or replaces it.
 */
final readonly class ExtractProjectFile
{
    public function __construct(private FileTextExtractor $extractor) {}

    public function handle(ProjectFile $file): void
    {
        if ($file->status !== ProjectFileStatus::Processing) {
            return;
        }

        try {
            $data = $this->extractor->extract(Storage::disk(config('promobuilder.files.disk'))->path($file->path), $file->kind, $file->extension);
        } catch (Throwable $exception) {
            report($exception);
            $file->update(['status' => ProjectFileStatus::Failed, 'error' => Str::limit($exception->getMessage(), 500)]);

            return;
        }

        $file->update([
            'status' => ProjectFileStatus::Ready,
            'summary' => Str::limit($data->summary, 250),
            'content' => $data->content,
        ]);
    }
}
