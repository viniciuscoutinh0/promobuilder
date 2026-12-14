<?php

declare(strict_types=1);

namespace App\Data\Projects;

use App\Models\Project;

/**
 * A project started from a request: `queued` is false when the request could not run, so the
 * project opens empty and the person is told why; `refusals` say which attachments it refused and why.
 */
final readonly class StartedProjectData
{
    /**
     * @param  list<string>  $refusals  one notice per attached file or tagged company data that could not be kept
     * @param  string|null  $notQueuedNotice  why the request was not sent, for people (when not queued)
     */
    public function __construct(
        public Project $project,
        public bool $queued,
        public array $refusals = [],
        public ?string $notQueuedNotice = null,
    ) {}
}
