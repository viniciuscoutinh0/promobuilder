<?php

declare(strict_types=1);

namespace App\Actions\Preview;

use App\Exceptions\Preview\PreviewAccessDenied;
use App\Models\Project;
use App\Services\Auth\HostSessionStore;

/**
 * Turns a one-time code into a preview session token for that project only.
 */
final readonly class ExchangePreviewCode
{
    public const int SESSION_MINUTES = 720;

    public function __construct(private HostSessionStore $sessions) {}

    public function handle(Project $project, string $code): string
    {
        $grant = $this->sessions->consumeCode(IssuePreviewCode::SCOPE, $code);

        if ($grant === null || $grant['project_id'] !== $project->id) {
            throw PreviewAccessDenied::invalidCode();
        }

        return $this->sessions->start(IssuePreviewCode::SCOPE, $grant, self::SESSION_MINUTES);
    }
}
