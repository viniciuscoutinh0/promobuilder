<?php

declare(strict_types=1);

namespace App\Services\Evals;

/**
 * What the eval measures in an app's files: which are tests, and which code the agent owns (src/,
 * minus the shadcn components the template ships in src/components/ui/).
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
        return str_starts_with($path, 'src/') && ! str_starts_with($path, 'src/components/ui/');
    }

    /**
     * The tests the app holds: under src/, where the template's test runner looks.
     *
     * @param  list<string>  $paths
     */
    public static function countTests(array $paths): int
    {
        return count(array_filter($paths, fn (string $path): bool => str_starts_with($path, 'src/') && self::isTest($path)));
    }
}
