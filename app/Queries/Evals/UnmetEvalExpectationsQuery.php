<?php

declare(strict_types=1);

namespace App\Queries\Evals;

use App\Data\Evals\EvalCaseData;
use App\Models\Project;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Str;

/**
 * Checks the project's code against what an eval case expects.
 */
final readonly class UnmetEvalExpectationsQuery
{
    public function __construct(private ProjectWorkspace $workspace) {}

    /**
     * @return list<string> One line per unmet expectation: `file <pattern>` or `text "<text>"`.
     */
    public function handle(Project $project, EvalCaseData $case): array
    {
        $files = $this->workspace->listFiles($project);
        $unmet = [];

        foreach ($case->expectFiles as $pattern) {
            if (! array_any($files, fn (string $file): bool => fnmatch($pattern, $file, FNM_PATHNAME))) {
                $unmet[] = "file {$pattern}";
            }
        }

        if ($case->expectContains === []) {
            return $unmet;
        }

        $source = implode("\n", array_map(
            fn (string $file): string => $this->workspace->readFile($project, $file),
            array_values(array_filter($files, fn (string $file): bool => Str::startsWith($file, 'src/') && ! Str::startsWith($file, 'src/components/ui/'))),
        ));

        foreach ($case->expectContains as $text) {
            if (! str_contains($source, $text)) {
                $unmet[] = "text \"{$text}\"";
            }
        }

        return $unmet;
    }
}
