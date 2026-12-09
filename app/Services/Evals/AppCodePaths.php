<?php

declare(strict_types=1);

namespace App\Services\Evals;

use App\Services\Builder\BuilderContract;

/**
 * What the eval measures in a project's files: which are tests, and which code the agent owns (src/,
 * minus the shadcn components the template ships in src/components/ui/, the slide layouts and
 * presenter of a presentation in src/deck/, and the files the builder always replaces).
 */
final readonly class AppCodePaths
{
    /**
     * Test files, as git pathspecs and fnmatch patterns ('*' crosses folders).
     */
    public const array TESTS = ['*.test.ts', '*.test.tsx'];

    public static function isTest(string $path): bool
    {
        return array_any(self::TESTS, fn (string $pattern): bool => fnmatch($pattern, $path));
    }

    public static function isAgentOwned(string $path): bool
    {
        return str_starts_with($path, 'src/')
            && ! str_starts_with($path, 'src/components/ui/')
            && ! str_starts_with($path, 'src/deck/')
            && ! in_array($path, BuilderContract::platformFiles(), true);
    }

    /**
     * The tests the app holds: under src/, where the template's test runner looks.
     *
     * @param  list<string>  $paths
     */
    public static function countTests(array $paths): int
    {
        return count(array_filter($paths, fn (string $path): bool => self::isAgentOwned($path) && self::isTest($path)));
    }
}
