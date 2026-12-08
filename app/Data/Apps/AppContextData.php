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
        /** The version the host serves; null for a preview not built yet. */
        public ?int $versionId = null,
        /** @var list<string> the app's roles the user holds here (ADR 0013) */
        public array $roles = [],
    ) {}
}
