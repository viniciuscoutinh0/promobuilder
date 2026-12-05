<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Versions\BuildVersion;
use App\Actions\Versions\FailBuild;
use App\Enums\BuildFailure;
use App\Models\Version;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class BuildVersionJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    // Above services.builder.timeout: the HTTP call gives up first.
    public int $timeout = 300;

    public function __construct(public readonly int $versionId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 15, 60];
    }

    public function handle(BuildVersion $action): void
    {
        $version = Version::query()->find($this->versionId);

        if ($version === null) {
            return;
        }

        $action->handle($version);
    }

    public function failed(Throwable $exception): void
    {
        $version = Version::query()->find($this->versionId);

        if ($version !== null) {
            app(FailBuild::class)->handle($version, BuildFailure::Internal, 'O serviço de build não respondeu. Tente novamente.');
        }
    }
}
