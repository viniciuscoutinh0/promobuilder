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
        /** Null for an anonymous visitor of a public app (ADR 0024). */
        public ?User $user,
        public AppEnvironment $environment,
        public AppManifestData $manifest,
        /** The version the host serves; null for a preview not built yet. */
        public ?int $versionId = null,
        /** @var (Closure(): array<string, list<array<string, string>|null>>)|null */
        private ?Closure $resolveGrants = null,
    ) {}

    public function signedIn(): bool
    {
        return $this->user !== null;
    }

    /**
     * @return list<string>
     */
    public function roles(): array
    {
        return array_keys($this->grants());
    }

    /**
     * The roles with the scopes of their assignments, resolved on first use: most gateway calls
     * never need them.
     *
     * @return array<string, list<array<string, string>|null>>
     */
    public function grants(): array
    {
        return $this->resolveGrants === null ? [] : once($this->resolveGrants);
    }
}
