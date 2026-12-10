<?php

declare(strict_types=1);

namespace App\Queries\Evals;

use App\Data\Evals\EvalCaseData;
use App\Models\Project;
use App\Services\Builder\BuilderContract;
use App\Services\Evals\AppCodePaths;
use App\Services\Workspace\ProjectWorkspace;

final readonly class UnmetEvalExpectationsQuery
{
    public function __construct(private ProjectWorkspace $workspace) {}

    /**
     * @return list<string> One line per unmet expectation: `file <pattern>`, `text "<text>"`,
     *                      `config "<text>"` or `absent <pattern>`.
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

        $config = in_array(BuilderContract::appConfigFile(), $files, true) ? $this->workspace->readFile($project, BuilderContract::appConfigFile()) : '';

        foreach ($case->expectConfig as $text) {
            if (! str_contains($config, $text)) {
                $unmet[] = "config \"{$text}\"";
            }
        }

        if ($case->expectContains === [] && $case->expectAbsent === []) {
            return $unmet;
        }

        $source = implode("\n", array_map(
            fn (string $file): string => $this->workspace->readFile($project, $file),
            array_values(array_filter($files, fn (string $file): bool => AppCodePaths::isAgentOwned($file, $project->kind))),
        ));

        foreach ($case->expectContains as $text) {
            if (! str_contains($source, $text)) {
                $unmet[] = "text \"{$text}\"";
            }
        }

        foreach ($case->expectAbsent as $pattern) {
            if (preg_match($pattern, $source) === 1) {
                $unmet[] = "absent {$pattern}";
            }
        }

        return $unmet;
    }
}
