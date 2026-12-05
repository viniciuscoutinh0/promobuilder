<?php

declare(strict_types=1);

namespace App\Data\Apps;

use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Models\User;

final readonly class AppContextData
{
    public function __construct(
        public Project $project,
        public User $user,
        public AppEnvironment $environment,
        public AppManifestData $manifest,
    ) {}
}
