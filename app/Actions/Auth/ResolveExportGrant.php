<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\HostKind;
use App\Exceptions\Auth\HostAccessDenied;
use App\Exceptions\Auth\HostSessionInvalid;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use App\Services\Auth\ExportTokens;

/**
 * The person and version behind an export token, checked on every request like a session: the
 * token stops working when the person loses access or another version is published.
 */
final readonly class ResolveExportGrant
{
    public function __construct(private ExportTokens $tokens) {}

    /**
     * @return array{User, Version}
     *
     * @throws HostSessionInvalid when the token is no export token of this project.
     * @throws HostAccessDenied when its person may no longer open the deck, or its version is no longer published.
     */
    public function handle(Project $project, string $token): array
    {
        $grant = $this->tokens->find($token);

        if ($grant === null || $grant->projectId !== $project->id) {
            throw HostSessionInvalid::invalidToken(HostKind::App);
        }

        $user = User::query()->find($grant->userId);
        $version = $project->publishedVersion()->first();

        if ($user === null || ! $user->can(HostKind::App->ability(), $project) || $version?->id !== $grant->versionId) {
            throw HostAccessDenied::notAllowed(HostKind::App);
        }

        return [$user, $version];
    }
}
