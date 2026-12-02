<?php

declare(strict_types=1);

namespace App\Data\Projects;

use App\Models\Project;

/**
 * A project started from a request: `queued` is false when the request could not run, so the
 * project opens empty and the person is told why.
 */
final readonly class StartedProjectData
{
    public function __construct(
        public Project $project,
        public bool $queued,
    ) {}
}
