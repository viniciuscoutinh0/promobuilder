<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\ExportGrantData;
use App\Enums\HostKind;
use App\Exceptions\Apps\AppForbidden;
use App\Exceptions\Apps\AppUnauthenticated;
use App\Models\Project;
use App\Services\Auth\ExportTokens;

/**
 * The person and version behind an export token, checked on every request like a session: the
 * token stops working when the person loses access or another version is published.
 */
final readonly class ResolveExportGrant
{
    public function __construct(private ExportTokens $tokens) {}

    /**
     * @throws AppUnauthenticated when the token is no export token of this project.
     * @throws AppForbidden when its person may no longer open the deck, or its version is no longer published.
     */
    public function handle(Project $project, string $token): ExportGrantData
    {
        $grant = $this->tokens->find($token);

        if ($grant === null || $grant->version->project_id !== $project->id) {
            throw AppUnauthenticated::exportTokenInvalid();
        }

        if (! $grant->user->can(HostKind::App->ability(), $project) || $project->published_version_id !== $grant->version->id) {
            throw AppForbidden::noAccess();
        }

        return $grant;
    }
}
