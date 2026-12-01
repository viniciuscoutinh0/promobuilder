<?php

declare(strict_types=1);

namespace App\Services\Builder;

use App\Data\Builder\BuildResultData;
use App\Data\Builder\CheckResultData;
use App\Data\Visual\VisualElementData;
use App\Data\Visual\VisualTargetData;
use App\Exceptions\Builder\BuildAlreadyRunning;
use App\Exceptions\Builder\BuilderUnavailable;
use App\Exceptions\Builder\ChecksBusy;
use App\Exceptions\Visual\VisualEditUnsupported;
use App\Models\Version;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Talks to the isolated builder container (.docker/builder/server.mjs).
 */
final readonly class BuilderClient
{
    /**
     * @param  bool  $runChecks  Also run the tests and the lint errors check before the build.
     */
    public function build(Version $version, string $projectPublicId, bool $runChecks = false): BuildResultData
    {
        try {
            $response = $this->http()
                ->timeout((int) config('services.builder.timeout'))
                ->post('/build', [
                    'project' => $projectPublicId,
                    'sha' => $version->commit_sha,
                    'version' => $version->number,
                    'checks' => $runChecks,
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
     * Type check, tests and lint of a commit, run in the isolated checker container.
     */
    public function check(string $projectPublicId, string $sha): CheckResultData
    {
        try {
            $response = $this->http()
                ->timeout((int) config('services.builder.check_timeout', 120))
                ->post('/check', ['project' => $projectPublicId, 'sha' => $sha]);
        } catch (ConnectionException $exception) {
            throw BuilderUnavailable::because($exception->getMessage(), $exception);
        }

        if ($response->status() === 429) {
            throw ChecksBusy::forProject($projectPublicId);
        }

        if ($response->failed()) {
            throw BuilderUnavailable::because("HTTP {$response->status()}");
        }

        /** @var array{ok?: mixed, steps?: mixed} $payload */
        $payload = $response->json() ?? [];

        return CheckResultData::fromResponse($payload);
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
            $response = $this->http()
                ->timeout(30)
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

    private function http(): PendingRequest
    {
        $request = Http::baseUrl((string) config('services.builder.url'))->acceptJson();
        $token = (string) config('services.builder.token');

        return $token === '' ? $request : $request->withToken($token);
    }
}
