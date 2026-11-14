<?php

declare(strict_types=1);

namespace App\Data\Apps;

use App\Enums\AppEnvironment;
use App\Exceptions\Apps\AppTableNotDeclared;
use App\Models\Project;
use App\Models\User;
use App\Services\Apps\AppManifest;

/**
 * Who is calling the gateway, for which app and data environment, under which manifest.
 */
final readonly class AppContextData
{
    public function __construct(
        public Project $project,
        public User $user,
        public AppEnvironment $environment,
        public AppManifest $manifest,
    ) {}

    public function table(string $name): AppTableData
    {
        $access = $this->manifest->access($name) ?? throw AppTableNotDeclared::named($name);

        return new AppTableData($this->project, $this->environment, $name, $access, $this->user->id);
    }
}
