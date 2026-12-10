<?php

declare(strict_types=1);

namespace App\Services\Evals;

use App\Enums\ProjectKind;
use App\Services\Builder\BuilderContract;

/**
 * What the eval measures in a project's files: which are tests, and which code the agent owns (src/,
 * minus the shadcn components the template ships in src/components/ui/ and the platform files of
 * the project's kind in BuilderContract).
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

    public static function isAgentOwned(string $path, ProjectKind $kind): bool
    {
        return str_starts_with($path, 'src/')
            && ! str_starts_with($path, 'src/components/ui/')
            && ! BuilderContract::isPlatformPath($path, $kind);
    }

    /**
     * The tests the app holds: under src/, where the template's test runner looks.
     *
     * @param  list<string>  $paths
     */
    public static function countTests(array $paths, ProjectKind $kind): int
    {
        return count(array_filter($paths, fn (string $path): bool => self::isAgentOwned($path, $kind) && self::isTest($path)));
    }
}
