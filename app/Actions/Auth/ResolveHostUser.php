<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\HostKind;
use App\Exceptions\Auth\HostAccessDenied;
use App\Exceptions\Auth\HostSessionInvalid;
use App\Models\Project;
use App\Models\User;
use App\Services\Auth\HostSessionStore;

/**
 * The user behind a session cookie of a preview or app host, checked against the policy again:
 * a session outlives the access that opened it.
 */
final readonly class ResolveHostUser
{
    public function __construct(private HostSessionStore $sessions) {}

    /**
     * @throws HostSessionInvalid when the token is no session of this host and project.
     * @throws HostAccessDenied when its user may no longer open the host.
     */
    public function handle(HostKind $host, Project $project, string $token): User
    {
        $grant = $this->sessions->find($host, $token);

        if ($grant === null || $grant->projectId !== $project->id) {
            throw HostSessionInvalid::invalidToken($host);
        }

        $user = User::query()->find($grant->userId);

        if ($user === null || ! $user->can($host->ability(), $project)) {
            throw HostAccessDenied::notAllowed($host);
        }

        return $user;
    }
}
