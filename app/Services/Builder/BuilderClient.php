<?php

declare(strict_types=1);

namespace App\Services\Builder;

use App\Data\Builder\BuildResultData;
use App\Data\Visual\VisualElementData;
use App\Data\Visual\VisualTargetData;
use App\Exceptions\Builder\BuildAlreadyRunning;
use App\Exceptions\Builder\BuilderUnavailable;
use App\Exceptions\Visual\VisualEditUnsupported;
use App\Models\Version;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Talks to the isolated builder container (.docker/builder/server.mjs).
 */
final readonly class BuilderClient
{
    public function build(Version $version, string $projectPublicId): BuildResultData
    {
        try {
            $response = Http::baseUrl((string) config('services.builder.url'))
                ->timeout((int) config('services.builder.timeout'))
                ->acceptJson()
                ->post('/build', [
                    'project' => $projectPublicId,
                    'sha' => $version->commit_sha,
                    'version' => $version->number,
                ]);
        } catch (ConnectionException $exception) {
            throw BuilderUnavailable::because($exception->getMessage(), $exception);
        }

        if ($response->status() === 409) {
            throw BuildAlreadyRunning::forProject($projectPublicId);
        }

        if ($response->failed()) {
            throw BuilderUnavailable::because("HTTP {$response->status()}");
        }

        /** @var array{ok?: mixed, log?: mixed, appConfig?: mixed, db?: mixed} $payload */
        $payload = $response->json() ?? [];

        return BuildResultData::fromResponse($payload);
    }

    /**
     * Reads one JSX element of $source (Visual Edits); nothing is written.
     */
    public function inspectElement(string $source, VisualTargetData $target): VisualElementData
    {
        $payload = $this->visual('/visual/inspect', $source, $target, []);

        return VisualElementData::fromResponse($target, is_array($payload['element'] ?? null) ? $payload['element'] : []);
    }

    /**
     * @return string $source with the element's text and/or classes changed (null leaves it as is).
     */
    public function applyVisualEdit(string $source, VisualTargetData $target, ?string $text, ?string $className): string
    {
        $changes = array_filter(['text' => $text, 'className' => $className], fn (?string $value): bool => $value !== null);
        $payload = $this->visual('/visual/apply', $source, $target, $changes);

        if (! is_string($payload['source'] ?? null)) {
            throw BuilderUnavailable::because('visual edit answered without a source');
        }

        return $payload['source'];
    }

    /**
     * @param  array<string, string>  $changes
     * @return array<string, mixed>
     */
    private function visual(string $endpoint, string $source, VisualTargetData $target, array $changes): array
    {
        try {
            $response = Http::baseUrl((string) config('services.builder.url'))
                ->timeout(30)
                ->acceptJson()
                ->post($endpoint, ['source' => $source, 'line' => $target->line, 'column' => $target->column, ...$changes]);
        } catch (ConnectionException $exception) {
            throw BuilderUnavailable::because($exception->getMessage(), $exception);
        }

        if ($response->failed()) {
            throw BuilderUnavailable::because("HTTP {$response->status()}");
        }

        /** @var array<string, mixed> $payload */
        $payload = $response->json() ?? [];

        if (($payload['ok'] ?? false) !== true) {
            throw VisualEditUnsupported::because(
                is_string($payload['reason'] ?? null) ? $payload['reason'] : 'failed',
                is_string($payload['message'] ?? null) ? $payload['message'] : 'The builder could not edit the element.',
            );
        }

        return $payload;
    }
}
