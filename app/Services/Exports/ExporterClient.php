<?php

declare(strict_types=1);

namespace App\Services\Exports;

use App\Enums\DeckExportFormat;
use App\Exceptions\Exports\ExportFailed;
use App\Models\User;
use App\Models\Version;
use App\Services\Auth\ExportTokens;
use App\Services\Decks\DeckContract;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Asks the exporter (builder_exporter) for the file of a published deck, as one person (ADR 0016).
 */
final readonly class ExporterClient
{
    /** nginx's internal export port of the apps server: the export token counts only there. */
    public const int NGINX_EXPORT_PORT = 8081;

    /**
     * The longest one export takes, from the request to the file. The export and delivery jobs,
     * the export token and the user's message derive from it.
     */
    public const int TIMEOUT_SECONDS = 110;

    /** The exporter stops this much earlier, so its "timeout" answer arrives before the connection is cut. */
    private const int EXPORTER_MARGIN_SECONDS = 10;

    public function __construct(private ExportTokens $tokens) {}

    /**
     * @return string The file's contents.
     *
     * @throws ExportFailed
     */
    public function export(Version $version, User $user, DeckExportFormat $format): string
    {
        $url = "http://{$version->project->slug}.".config('promobuilder.apps_domain').':'.self::NGINX_EXPORT_PORT.'/?'.DeckContract::exportQuery();

        try {
            $response = Http::withToken((string) config('services.exporter.token'))
                ->timeout(self::TIMEOUT_SECONDS)
                ->post(rtrim((string) config('services.exporter.url'), '/').'/export', [
                    'url' => $url,
                    'token' => $this->tokens->issue($version, $user),
                    'format' => $format->value,
                    'timeoutMs' => (self::TIMEOUT_SECONDS - self::EXPORTER_MARGIN_SECONDS) * 1000,
                ]);
        } catch (ConnectionException $exception) {
            throw ExportFailed::unavailable($exception);
        }

        if ($response->successful()) {
            return $response->body();
        }

        $errors = DeckContract::exportErrors();

        // Any other code is the platform's or the exporter's fault.
        throw match ($response->json('error')) {
            $errors['timeout'] => ExportFailed::tookTooLong(),
            $errors['deckUnavailable'] => ExportFailed::deckDidNotOpen(),
            $errors['unsupportedDeck'] => ExportFailed::unsupportedDeck(),
            default => ExportFailed::unexpected(),
        };
    }
}
