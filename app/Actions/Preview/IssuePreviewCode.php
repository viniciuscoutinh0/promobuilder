<?php

declare(strict_types=1);

namespace App\Actions\Preview;

use App\Exceptions\Preview\PreviewAccessDenied;
use App\Models\Project;
use App\Models\User;
use App\Services\Auth\HostSessionStore;

/**
 * One-time code that carries the platform login over to the preview host (another origin).
 */
final readonly class IssuePreviewCode
{
    public const string SCOPE = 'preview';

    public const int TTL_SECONDS = 60;

    public function __construct(private HostSessionStore $sessions) {}

    public function handle(Project $project, User $user): string
    {
        if (! $user->can('view', $project)) {
            throw PreviewAccessDenied::notAllowed();
        }

        return $this->sessions->issueCode(self::SCOPE, ['project_id' => $project->id, 'user_id' => $user->id], self::TTL_SECONDS);
    }
}
