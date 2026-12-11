<?php

declare(strict_types=1);

namespace App\Services\Exports;

use App\Data\Exports\DeckExportData;
use App\Enums\DeckExportFormat;
use App\Enums\DeckExportStatus;
use App\Exceptions\Apps\AppDeckExportBusy;
use App\Exceptions\Exports\ExportFailed;
use App\Jobs\DeliverDeckJob;
use App\Jobs\ExportDeckJob;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The exports of published decks (ADR 0016): their state in the cache and their files on the local
 * disk. A file serves the same person, version and format for KEEP_SECONDS; after that the next
 * request exports again with fresh data.
 */
final readonly class DeckExports
{
    public const int KEEP_SECONDS = 300;

    /**
     * Exports one person may have queued or running at once. The exporter draws two at a time for
     * everyone: one person asking for many must not make the others' exports wait until lost.
     */
    public const int MAX_ACTIVE_PER_USER = 2;

    private const string DIRECTORY = 'deck-exports';

    /** The minute a queued job gets to be picked up. */
    private const int START_MARGIN_SECONDS = 60;

    /** The record outlives its file and its stale cut-off, so the page always learns how it ended. */
    private const int RECORD_SECONDS = 3 * self::KEEP_SECONDS;

    /**
     * An export still queued or running after this long is taken as lost. An exports worker
     * (compose.yaml) may first finish a delivery, then runs the export itself.
     */
    public static function staleSeconds(): int
    {
        return DeliverDeckJob::timeoutSeconds() + ExportDeckJob::TIMEOUT_SECONDS + self::START_MARGIN_SECONDS;
    }

    /**
     * The export this person may reuse for this version and format: done within KEEP_SECONDS, or
     * still on its way.
     */
    public function reusable(int $versionId, int $userId, DeckExportFormat $format): ?DeckExportData
    {
        $id = Cache::get($this->currentKey($versionId, $userId, $format));
        $export = is_string($id) ? $this->find($id) : null;

        return match ($export?->status) {
            DeckExportStatus::Done => $this->hasFile($export) ? $export : null,
            DeckExportStatus::Queued, DeckExportStatus::Running => $this->lost($export) ? null : $export,
            DeckExportStatus::Failed, null => null,
        };
    }

    public function start(int $projectId, int $versionId, int $userId, DeckExportFormat $format): DeckExportData
    {
        $export = new DeckExportData((string) Str::ulid(), $projectId, $versionId, $userId, $format, DeckExportStatus::Queued, now()->getTimestamp());

        $this->save($export);
        Cache::put($this->currentKey($versionId, $userId, $format), $export->id, self::RECORD_SECONDS);
        Cache::put($this->userKey($userId), [...$this->activeIds($userId), $export->id], self::RECORD_SECONDS);

        return $export;
    }

    /**
     * How many of this person's exports are queued or running.
     */
    public function activeCount(int $userId): int
    {
        return count($this->activeIds($userId));
    }

    /**
     * @return list<string>
     */
    private function activeIds(int $userId): array
    {
        /** @var list<string> $ids */
        $ids = Cache::get($this->userKey($userId), []);

        return array_values(array_filter($ids, function (string $id): bool {
            $export = $this->find($id);

            return $export !== null && ! $export->status->isFinal() && ! $this->lost($export);
        }));
    }

    public function find(string $id): ?DeckExportData
    {
        return DeckExportData::fromStored(Cache::get($this->key($id)));
    }

    /**
     * The export, failed if it is still queued or running past staleSeconds(): its job was lost, and
     * the page waiting on it must stop.
     */
    public function settle(DeckExportData $export): DeckExportData
    {
        return $this->lost($export) ? $this->failed($export, ExportFailed::lost()) : $export;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T Run alone for this version, person and format, so two clicks start one export.
     *
     * @throws AppDeckExportBusy when another request keeps the turn too long.
     */
    public function exclusively(int $versionId, int $userId, DeckExportFormat $format, callable $callback): mixed
    {
        try {
            return Cache::lock("deck-export:lock:{$versionId}:{$userId}:{$format->value}", 10)->block(5, $callback);
        } catch (LockTimeoutException) {
            throw AppDeckExportBusy::requested();
        }
    }

    public function running(DeckExportData $export): DeckExportData
    {
        return $this->save($export->with(DeckExportStatus::Running));
    }

    public function done(DeckExportData $export, string $contents): DeckExportData
    {
        $this->disk()->put($this->path($export), $contents);

        return $this->save($export->with(DeckExportStatus::Done, now()->getTimestamp()));
    }

    public function failed(DeckExportData $export, ExportFailed $failure): DeckExportData
    {
        return $this->save($export->with(DeckExportStatus::Failed, now()->getTimestamp(), $failure->getMessage()));
    }

    /**
     * The file of a done export still kept, as a download named $fileName; null once it is gone.
     */
    public function download(DeckExportData $export, string $fileName): ?StreamedResponse
    {
        if (! $this->hasFile($export)) {
            return null;
        }

        return $this->disk()->download($this->path($export), $fileName, [
            'Content-Type' => $export->format->mimeType(),
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Deletes the files no download serves any more: past KEEP_SECONDS since they were made, or of
     * an export whose record is gone.
     *
     * @return int Files deleted.
     */
    public function prune(): int
    {
        $old = array_values(array_filter($this->disk()->files(self::DIRECTORY), function (string $path): bool {
            $export = $this->find(pathinfo($path, PATHINFO_FILENAME));

            // A running export's file may be written already: done() records the status after it.
            return $export === null || ($export->status->isFinal() && ! $this->kept($export));
        }));

        $this->disk()->delete($old);

        return count($old);
    }

    private function kept(DeckExportData $export): bool
    {
        return $export->status === DeckExportStatus::Done && now()->getTimestamp() - (int) $export->finishedAt < self::KEEP_SECONDS;
    }

    private function hasFile(DeckExportData $export): bool
    {
        return $this->kept($export) && $this->disk()->exists($this->path($export));
    }

    private function lost(DeckExportData $export): bool
    {
        return ! $export->status->isFinal() && now()->getTimestamp() - $export->requestedAt >= self::staleSeconds();
    }

    private function path(DeckExportData $export): string
    {
        return self::DIRECTORY."/{$export->id}.{$export->format->value}";
    }

    private function disk(): FilesystemAdapter
    {
        /** @var FilesystemAdapter */
        return Storage::disk('local');
    }

    private function save(DeckExportData $export): DeckExportData
    {
        Cache::put($this->key($export->id), $export->toArray(), self::RECORD_SECONDS);

        return $export;
    }

    private function key(string $id): string
    {
        return "deck-export:{$id}";
    }

    private function userKey(int $userId): string
    {
        return "deck-export:active:{$userId}";
    }

    private function currentKey(int $versionId, int $userId, DeckExportFormat $format): string
    {
        return "deck-export:current:{$versionId}:{$userId}:{$format->value}";
    }
}
