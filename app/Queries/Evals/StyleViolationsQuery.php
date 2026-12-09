<?php

declare(strict_types=1);

namespace App\Queries\Evals;

use App\Models\Project;
use App\Services\Evals\AppCodePaths;
use App\Services\Workspace\ProjectWorkspace;

/**
 * Colors the agent wrote outside the Promofarma design tokens: hex values, Tailwind palette colors
 * and white/black. Measures how well generated code keeps to the design system (docs/design.md, 8d).
 */
final readonly class StyleViolationsQuery
{
    private const string PALETTE = 'red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose|slate|gray|zinc|neutral|stone';

    private const string UTILITIES = 'bg|text|border|ring|outline|fill|stroke|from|via|to|divide|placeholder|decoration|shadow|accent|caret';

    public function __construct(private ProjectWorkspace $workspace) {}

    /**
     * @return list<string> One `path: match` per violation, by file name.
     */
    public function handle(Project $project): array
    {
        $pattern = '/(?<![\w-])(?:(?:'.self::UTILITIES.')-(?:(?:'.self::PALETTE.')-\d{2,3}|white|black)\b|#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?\b)/';
        $tokens = config('promobuilder.design_tokens.css_file');
        $files = array_filter(
            $this->workspace->listFiles($project),
            fn (string $file): bool => AppCodePaths::isAgentOwned($file, $project->kind)
                && $file !== $tokens
                && preg_match('/\.(tsx?|css)$/', $file) === 1,
        );
        sort($files);

        $violations = [];
        foreach ($files as $file) {
            preg_match_all($pattern, $this->workspace->readFile($project, $file), $matches);
            foreach ($matches[0] as $match) {
                $violations[] = "{$file}: {$match}";
            }
        }

        return $violations;
    }
}
