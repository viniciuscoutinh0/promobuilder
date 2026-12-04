<?php

declare(strict_types=1);

namespace App\Services\Preview;

use App\Enums\HostKind;
use App\Models\Project;

/**
 * URLs on the preview host. Kept for Projects\Show until it reads them from HostKind::Preview.
 */
final readonly class PreviewUrl
{
    public function base(Project $project): string
    {
        return HostKind::Preview->origin($project);
    }

    public function origin(Project $project): string
    {
        return HostKind::Preview->origin($project);
    }

    public function entry(Project $project, string $code): string
    {
        return HostKind::Preview->entryUrl($project, $code);
    }
}
