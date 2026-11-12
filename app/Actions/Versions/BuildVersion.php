<?php

declare(strict_types=1);

namespace App\Actions\Versions;

use App\Enums\BuildStatus;
use App\Models\Version;
use App\Services\Builder\BuilderClient;

final readonly class BuildVersion
{
    public function __construct(private BuilderClient $builder) {}

    public function handle(Version $version): Version
    {
        if ($version->build_status->isFinal()) {
            return $version;
        }

        $version->update(['build_status' => BuildStatus::Building]);

        $result = $this->builder->build($version, $version->project()->value('public_id'));

        $version->update([
            'build_status' => $result->succeeded ? BuildStatus::Succeeded : BuildStatus::Failed,
            'build_log' => $result->log === '' ? null : $result->log,
            'built_at' => now(),
        ]);

        return $version;
    }
}
