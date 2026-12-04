<?php

declare(strict_types=1);

namespace App\Actions\Preview;

use App\Actions\Auth\IssueHostCode;
use App\Enums\HostKind;
use App\Models\Project;
use App\Models\User;

/**
 * One-time code for the preview host. Kept for Projects\Show until it calls IssueHostCode itself.
 */
final readonly class IssuePreviewCode
{
    public function __construct(private IssueHostCode $issue) {}

    public function handle(Project $project, User $user): string
    {
        return $this->issue->handle(HostKind::Preview, $project, $user);
    }
}
