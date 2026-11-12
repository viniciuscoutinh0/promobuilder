<?php

declare(strict_types=1);

namespace App\Services\Builder;

use App\Data\Builder\BuildResultData;
use App\Exceptions\Builder\BuildAlreadyRunning;
use App\Exceptions\Builder\BuilderUnavailable;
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

        /** @var array{ok?: mixed, log?: mixed, appConfig?: mixed} $payload */
        $payload = $response->json() ?? [];

        return BuildResultData::fromResponse($payload);
    }
}
