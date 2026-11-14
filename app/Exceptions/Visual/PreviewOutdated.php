<?php

declare(strict_types=1);

namespace App\Exceptions\Visual;

use App\Models\Project;

/**
 * The preview does not show the current code, so data-src positions may point at other elements.
 */
final class PreviewOutdated extends VisualEditException
{
    public static function for(Project $project): self
    {
        return new self("The preview of project {$project->id} is not built from the current version.");
    }
}
