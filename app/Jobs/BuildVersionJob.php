<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Versions\BuildVersion;
use App\Enums\BuildFailure;
use App\Enums\BuildStatus;
use App\Models\Version;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class BuildVersionJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    // Above services.builder.timeout (260 s): the HTTP call gives up first.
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
        Version::query()
            ->whereKey($this->versionId)
            ->whereIn('build_status', BuildStatus::unfinishedValues())
            ->update([
                'build_status' => BuildStatus::Failed->value,
                'build_log' => 'O serviço de build não respondeu. Tente novamente.',
                'build_failure' => BuildFailure::Internal->value,
                'built_at' => now(),
            ]);
    }
}
