<?php

declare(strict_types=1);

namespace App\Actions\Files;

use App\Enums\ProjectFileStatus;
use App\Models\ProjectFile;
use App\Services\Files\FileTextExtractor;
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
            $data = $this->extractor->extract($file->local_path, $file->type());
        } catch (Throwable $exception) {
            report($exception);
            $this->fail($file, $exception->getMessage());

            return;
        }

        $file->update([
            'status' => ProjectFileStatus::Ready,
            'summary' => Str::limit($data->summary, 250),
            'content' => $data->content,
        ]);
    }

    /**
     * Gives up on a file still being read. One already read keeps its result.
     */
    public function fail(ProjectFile $file, string $reason): void
    {
        ProjectFile::query()
            ->whereKey($file->id)
            ->where('status', ProjectFileStatus::Processing->value)
            ->update(['status' => ProjectFileStatus::Failed->value, 'error' => Str::limit($reason, 500)]);

        $file->refresh();
    }
}
