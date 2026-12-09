<?php

declare(strict_types=1);

namespace App\Actions\Exports;

use App\Services\Exports\DeckExports;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes export files no download serves any more (kept DeckExports::KEEP_SECONDS).
 */
final readonly class PruneDeckExports
{
    /**
     * @return int Files deleted.
     */
    public function handle(): int
    {
        $disk = Storage::disk('local');
        $cutoff = now()->getTimestamp() - DeckExports::KEEP_SECONDS;
        $old = array_values(array_filter($disk->files(DeckExports::DIRECTORY), fn (string $path): bool => $disk->lastModified($path) < $cutoff));

        $disk->delete($old);

        return count($old);
    }
}
