<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\HostSessionData;
use App\Enums\HostKind;
use App\Exceptions\Auth\HostSessionInvalid;
use App\Models\Project;
use App\Services\Auth\HostSessionStore;

/**
 * Turns a one-time code into a session on that host of that project only.
 */
final readonly class ExchangeHostCode
{
    public function __construct(private HostSessionStore $sessions) {}

    /**
     * @throws HostSessionInvalid
     */
    public function handle(HostKind $host, Project $project, string $code): HostSessionData
    {
        $grant = $this->sessions->consumeCode($host, $code);

        if ($grant === null || $grant->projectId !== $project->id) {
            throw HostSessionInvalid::invalidCode($host);
        }

        return new HostSessionData($this->sessions->start($host, $grant), $grant->path);
    }
}
