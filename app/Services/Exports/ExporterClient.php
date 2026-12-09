<?php

declare(strict_types=1);

namespace App\Services\Exports;

use App\Enums\DeckExportFormat;
use App\Exceptions\Exports\ExportFailed;
use App\Models\User;
use App\Models\Version;
use App\Services\Auth\ExportTokens;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Asks the exporter (builder_exporter) for the file of a published deck, as one person (ADR 0016).
 */
final readonly class ExporterClient
{
    /** nginx's internal export port of the apps server: the export token counts only there. */
    public const int NGINX_EXPORT_PORT = 8081;

    /** Under the job's 120 s, so a slow export ends as a clear failure. */
    private const int TIMEOUT_SECONDS = 110;

    public function __construct(private ExportTokens $tokens) {}

    /**
     * @return string The file's contents.
     *
     * @throws ExportFailed
     */
    public function export(Version $version, User $user, DeckExportFormat $format): string
    {
        $project = $version->project;
        $url = "http://{$project->slug}.".config('promobuilder.apps_domain').':'.self::NGINX_EXPORT_PORT.'/?exportar';

        try {
            $response = Http::withToken((string) config('services.exporter.token'))
                ->timeout(self::TIMEOUT_SECONDS)
                ->post(rtrim((string) config('services.exporter.url'), '/').'/export', [
                    'url' => $url,
                    'token' => $this->tokens->issue($version, $user),
                    'format' => $format->value,
                ]);
        } catch (ConnectionException $exception) {
            throw str_contains($exception->getMessage(), 'timed out') ? ExportFailed::tookTooLong() : ExportFailed::unavailable($exception);
        }

        if ($response->status() === 504) {
            throw ExportFailed::tookTooLong();
        }

        if ($response->status() === 422) {
            throw ExportFailed::refused((string) ($response->json('error') ?? 'o deck publicado não abriu.'));
        }

        if (! $response->successful()) {
            throw ExportFailed::unavailable();
        }

        return $response->body();
    }
}
