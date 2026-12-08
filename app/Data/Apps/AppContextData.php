<?php

declare(strict_types=1);

namespace App\Data\Apps;

use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Models\User;
use Closure;

final readonly class AppContextData
{
    public function __construct(
        public Project $project,
        public User $user,
        public AppEnvironment $environment,
        public AppManifestData $manifest,
        /** The version the host serves; null for a preview not built yet. */
        public ?int $versionId = null,
        /** @var (Closure(): list<string>)|null */
        private ?Closure $resolveRoles = null,
    ) {}

    /**
     * The app's roles the user holds here (ADR 0013), resolved on first use: most gateway calls
     * never need them.
     *
     * @return list<string>
     */
    public function roles(): array
    {
        return $this->resolveRoles === null ? [] : once($this->resolveRoles);
    }
}
