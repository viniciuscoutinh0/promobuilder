<?php

declare(strict_types=1);

namespace App\Services\Exports;

use App\Data\Exports\DeckExportData;
use App\Enums\DeckExportFormat;
use App\Enums\DeckExportStatus;
use App\Exceptions\Exports\ExportFailed;
use App\Models\User;
use App\Models\Version;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The exports of published decks (ADR 0016): their state in the cache and their files on the local
 * disk. A file serves the same person, version and format for KEEP_SECONDS; after that the next
 * request exports again with fresh data.
 */
final readonly class DeckExports
{
    public const int KEEP_SECONDS = 300;

    /** An export still queued or running after this long is taken as lost. */
    public const int STALE_SECONDS = 180;

    public const string DIRECTORY = 'deck-exports';

    private const int RECORD_SECONDS = 900;

    /**
     * The export this person may reuse for this version and format: done within KEEP_SECONDS, or
     * still on its way.
     */
    public function reusable(Version $version, User $user, DeckExportFormat $format): ?DeckExportData
    {
        $id = Cache::get($this->currentKey($version->id, $user->id, $format));
        $export = is_string($id) ? $this->find($id) : null;

        if ($export === null) {
            return null;
        }

        $now = now()->getTimestamp();

        return match ($export->status) {
            DeckExportStatus::Done => $now - (int) $export->finishedAt < self::KEEP_SECONDS && Storage::disk('local')->exists($this->path($export)) ? $export : null,
            DeckExportStatus::Queued, DeckExportStatus::Running => $export,
            DeckExportStatus::Failed => null,
        };
    }

    public function start(Version $version, User $user, DeckExportFormat $format): DeckExportData
    {
        $export = new DeckExportData((string) Str::ulid(), $version->project_id, $version->id, $user->id, $format, DeckExportStatus::Queued, now()->getTimestamp());

        $this->save($export);
        Cache::put($this->currentKey($version->id, $user->id, $format), $export->id, self::RECORD_SECONDS);

        return $export;
    }

    /**
     * The export, an export still queued or running after STALE_SECONDS marked as failed: its job was
     * lost, and the page waiting on it must stop.
     */
    public function find(string $id): ?DeckExportData
    {
        $export = DeckExportData::fromStored(Cache::get($this->key($id)));

        if ($export !== null && ! $export->status->isFinal() && now()->getTimestamp() - $export->requestedAt >= self::STALE_SECONDS) {
            return $this->failed($export, ExportFailed::lost()->getMessage());
        }

        return $export;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T Run alone for this version, person and format, so two clicks start one export.
     */
    public function exclusively(Version $version, User $user, DeckExportFormat $format, callable $callback): mixed
    {
        return Cache::lock("deck-export:lock:{$version->id}:{$user->id}:{$format->value}", 10)->block(5, $callback);
    }

    public function running(DeckExportData $export): DeckExportData
    {
        return $this->save($export->with(DeckExportStatus::Running));
    }

    public function done(DeckExportData $export, string $contents): DeckExportData
    {
        Storage::disk('local')->put($this->path($export), $contents);

        return $this->save($export->with(DeckExportStatus::Done, now()->getTimestamp()));
    }

    public function failed(DeckExportData $export, string $message): DeckExportData
    {
        return $this->save($export->with(DeckExportStatus::Failed, now()->getTimestamp(), $message));
    }

    /**
     * The file of a done export still kept, as a path of the local disk.
     */
    public function file(DeckExportData $export): ?string
    {
        if ($export->status !== DeckExportStatus::Done || now()->getTimestamp() - (int) $export->finishedAt >= self::KEEP_SECONDS) {
            return null;
        }

        $path = $this->path($export);

        return Storage::disk('local')->exists($path) ? $path : null;
    }

    public function path(DeckExportData $export): string
    {
        return self::DIRECTORY."/{$export->id}.{$export->format->value}";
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

    private function currentKey(int $versionId, int $userId, DeckExportFormat $format): string
    {
        return "deck-export:current:{$versionId}:{$userId}:{$format->value}";
    }
}
