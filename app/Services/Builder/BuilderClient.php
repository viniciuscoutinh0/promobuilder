<?php

declare(strict_types=1);

namespace App\Services\Builder;

use App\Data\Builder\BuildResultData;
use App\Data\Builder\CheckResultData;
use App\Data\Visual\VisualElementData;
use App\Data\Visual\VisualTargetData;
use App\Enums\VisualRefusal;
use App\Exceptions\Builder\BuildAlreadyRunning;
use App\Exceptions\Builder\BuilderUnavailable;
use App\Exceptions\Builder\ChecksBusy;
use App\Exceptions\Visual\VisualEditUnsupported;
use App\Models\Project;
use App\Models\Version;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Talks to the isolated builder container (.docker/builder/server.mjs).
 */
final readonly class BuilderClient
{
    /**
     * Builds a version of the project into its preview and published outputs, behind the project's
     * build gate (Project::buildRunsChecks()).
     */
    public function build(Project $project, Version $version): BuildResultData
    {
        try {
            $response = $this->http()
                ->timeout((int) config('services.builder.timeout'))
                ->post('/build', [
                    'project' => $project->public_id,
                    'sha' => $version->commit_sha,
                    'version' => $version->number,
                    'checks' => $project->buildRunsChecks(),
                    'dbLimits' => [
                        'maxFiles' => (int) config('promobuilder.app_databases.max_files'),
                        'maxFileBytes' => (int) config('promobuilder.app_databases.max_file_bytes'),
                    ],
                ]);
        } catch (ConnectionException $exception) {
            throw BuilderUnavailable::because($exception->getMessage(), $exception);
        }

        if ($response->status() === 409) {
            throw BuildAlreadyRunning::forProject($project->public_id);
        }

        if ($response->failed()) {
            throw BuilderUnavailable::because($this->failureOf($response));
        }

        /** @var array{ok?: mixed, failure?: mixed, log?: mixed, appConfig?: mixed, db?: mixed} $payload */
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
                ->timeout((int) config('services.builder.check_timeout'))
                ->post('/check', ['project' => $projectPublicId, 'sha' => $sha]);
        } catch (ConnectionException $exception) {
            throw BuilderUnavailable::because($exception->getMessage(), $exception);
        }

        if ($response->status() === 429) {
            throw ChecksBusy::forProject($projectPublicId);
        }

        if ($response->failed()) {
            throw BuilderUnavailable::because($this->failureOf($response));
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

        // 429 (busy), 422 (a request the builder refused) and 5xx (a builder bug) alike.
        if ($response->failed()) {
            throw BuilderUnavailable::because($this->failureOf($response));
        }

        /** @var array<string, mixed> $payload */
        $payload = $response->json() ?? [];

        if (($payload['ok'] ?? false) !== true) {
            $reason = VisualRefusal::tryFrom(is_string($payload['reason'] ?? null) ? $payload['reason'] : '')
                ?? throw BuilderUnavailable::because('visual edit refused without a known reason');

            throw VisualEditUnsupported::because($reason, is_string($payload['message'] ?? null) ? $payload['message'] : 'The builder could not edit the element.');
        }

        return $payload;
    }

    /**
     * The status and the builder's own explanation ("error", "message" or "log"), for the logs.
     */
    private function failureOf(Response $response): string
    {
        $reason = collect(['error', 'message', 'log'])->map(fn (string $key): mixed => $response->json($key))->first(fn (mixed $value): bool => is_string($value));

        return "HTTP {$response->status()}".(is_string($reason) ? ": {$reason}" : '');
    }

    private function http(): PendingRequest
    {
        $request = Http::baseUrl((string) config('services.builder.url'))->acceptJson();
        $token = (string) config('services.builder.token');

        return $token === '' ? $request : $request->withToken($token);
    }
}
