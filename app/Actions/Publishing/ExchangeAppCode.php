<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Data\Publishing\AppSessionData;
use App\Exceptions\Publishing\AppSessionInvalid;
use App\Models\Project;
use App\Services\Auth\HostSessionStore;

/**
 * Turns a one-time code into a session on that published app only.
 */
final readonly class ExchangeAppCode
{
    public const int SESSION_MINUTES = 720;

    public function __construct(private HostSessionStore $sessions) {}

    public function handle(Project $project, string $code): AppSessionData
    {
        $grant = $this->sessions->consumeCode(IssueAppCode::SCOPE, $code);

        if ($grant === null || $grant['project_id'] !== $project->id) {
            throw AppSessionInvalid::invalidCode();
        }

        $token = $this->sessions->start(IssueAppCode::SCOPE, [
            'project_id' => $grant['project_id'],
            'user_id' => $grant['user_id'],
        ], self::SESSION_MINUTES);

        return new AppSessionData($token, (string) $grant['path']);
    }
}
