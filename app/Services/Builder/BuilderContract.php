<?php

declare(strict_types=1);

namespace App\Services\Builder;

use App\Enums\ProjectKind;

/**
 * What the platform and the builder agree on, read from the file the builder ships with
 * (.docker/builder/contract.json): one copy for both sides instead of two that drift.
 */
final class BuilderContract
{
    /** @var array{publicIdPattern: string, buildConfigPattern: string, projectKinds: list<string>, kindPlatformFiles: array<string, list<string>>, platformFiles: list<string>, maxSourceBytes: int, appConfig: array{file: string, maxBytes: int}, checker: array{maxArchiveBytes: int, skippedDirs: list<string>}, timeouts: array{buildMs: int, checkMs: int, checkerMs: int}, buildDirs: array{preview: string, live: string}, db: array{migrations: string, queries: string, maxFiles: int, maxFileBytes: int, maxTotalBytes: int}, buildFailures: list<string>, visualRefusals: list<string>}|null */
    private static ?array $contract = null;

    /**
     * Regex of a project's public id, without anchors (it is also a route constraint).
     */
    public static function publicIdPattern(): string
    {
        return self::contract()['publicIdPattern'];
    }

    /**
     * PCRE pattern of the root-level files a build tool would load and execute.
     */
    public static function buildConfigPattern(): string
    {
        return '/'.self::contract()['buildConfigPattern'].'/i';
    }

    /**
     * Kinds of project the builder knows (ADR 0014).
     *
     * @return list<string>
     */
    public static function projectKinds(): array
    {
        return self::contract()['projectKinds'];
    }

    /**
     * Files the builder always replaces with the platform's copy in one kind of project, by kind:
     * a presentation's layouts, presenter and rules (ADR 0015). A path ending in "/" is a folder.
     *
     * @return array<string, list<string>>
     */
    public static function kindPlatformFiles(): array
    {
        return self::contract()['kindPlatformFiles'];
    }

    /**
     * Whether the builder replaces the file with the platform's copy in a project of that kind.
     */
    public static function isPlatformPath(string $path, ProjectKind $kind): bool
    {
        foreach ([...self::platformFiles(), ...self::kindPlatformFiles()[$kind->value] ?? []] as $platform) {
            if ($path === $platform || (str_ends_with($platform, '/') && str_starts_with($path, $platform))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Files the builder always replaces with the platform's copy.
     *
     * @return list<string>
     */
    public static function platformFiles(): array
    {
        return self::contract()['platformFiles'];
    }

    /**
     * Largest source file the agent or the code editor may write; the builder sizes the Visual
     * Edits requests that carry one after it.
     */
    public static function maxSourceBytes(): int
    {
        return self::contract()['maxSourceBytes'];
    }

    /**
     * The app's data access rules at the project root, returned with every build.
     */
    public static function appConfigFile(): string
    {
        return self::contract()['appConfig']['file'];
    }

    /**
     * Largest app config the builder reads; the platform writes none above it.
     */
    public static function appConfigMaxBytes(): int
    {
        return self::contract()['appConfig']['maxBytes'];
    }

    /**
     * Seconds the builder may take on a build: waiting for the checks (when the project runs
     * them), then type check and builds.
     */
    public static function buildSeconds(): int
    {
        $timeouts = self::contract()['timeouts'];

        return intdiv($timeouts['checkMs'] + $timeouts['buildMs'], 1000);
    }

    /**
     * Seconds the builder waits for the checker on a check, upload included.
     */
    public static function checkSeconds(): int
    {
        return intdiv(self::contract()['timeouts']['checkMs'], 1000);
    }

    /**
     * Seconds the checker itself gives a project's type check, tests and lint.
     */
    public static function checkerSeconds(): int
    {
        return intdiv(self::contract()['timeouts']['checkerMs'], 1000);
    }

    /**
     * Folder of a version's build under the builds root, with {project} and {version} placeholders:
     * "preview" for the preview host, "live" for the published app. nginx serves these folders.
     *
     * @param  'preview'|'live'  $kind
     */
    public static function buildDir(string $kind): string
    {
        return self::contract()['buildDirs'][$kind];
    }

    /**
     * Folder of the app's migrations, read by the builder with every build.
     */
    public static function migrationsDirectory(): string
    {
        return self::contract()['db']['migrations'];
    }

    /**
     * Folder of the app's own queries, read by the builder with every build.
     */
    public static function queriesDirectory(): string
    {
        return self::contract()['db']['queries'];
    }

    /**
     * Largest file the builder reads from the database folders: what the platform writes there
     * stays under it (a seed migration is data, not code, so it may be larger than maxSourceBytes).
     */
    public static function maxDbFileBytes(): int
    {
        return self::contract()['db']['maxFileBytes'];
    }

    /**
     * Most .sql files the builder reads from one database folder.
     */
    public static function maxDbFiles(): int
    {
        return self::contract()['db']['maxFiles'];
    }

    /**
     * Most bytes the builder reads from the database folders together: it returns them with the
     * build, so this caps the build's answer.
     */
    public static function maxDbTotalBytes(): int
    {
        return self::contract()['db']['maxTotalBytes'];
    }

    /**
     * Folder of the app's email templates, read by the builder with every build (ADR 0012).
     */
    public static function emailsDirectory(): string
    {
        return self::contract()['emails']['dir'];
    }

    /**
     * Folder of the app's routines, read by the builder with every build (ADR 0022).
     */
    public static function routinesDirectory(): string
    {
        return self::contract()['routines']['dir'];
    }

    /**
     * Top-level folders the builder leaves out of what the checker gets: the checks never read
     * them, and they can be far larger than the checker accepts (uploads, seeds).
     *
     * @return list<string>
     */
    public static function checkerSkippedDirs(): array
    {
        return self::contract()['checker']['skippedDirs'];
    }

    /**
     * @return list<string>
     */
    public static function buildFailures(): array
    {
        return self::contract()['buildFailures'];
    }

    /**
     * @return list<string>
     */
    public static function visualRefusals(): array
    {
        return self::contract()['visualRefusals'];
    }

    /**
     * @return array{publicIdPattern: string, buildConfigPattern: string, projectKinds: list<string>, kindPlatformFiles: array<string, list<string>>, platformFiles: list<string>, maxSourceBytes: int, appConfig: array{file: string, maxBytes: int}, checker: array{maxArchiveBytes: int, skippedDirs: list<string>}, timeouts: array{buildMs: int, checkMs: int, checkerMs: int}, buildDirs: array{preview: string, live: string}, db: array{migrations: string, queries: string, maxFiles: int, maxFileBytes: int, maxTotalBytes: int}, buildFailures: list<string>, visualRefusals: list<string>}
     */
    private static function contract(): array
    {
        /** @var array{publicIdPattern: string, buildConfigPattern: string, projectKinds: list<string>, kindPlatformFiles: array<string, list<string>>, platformFiles: list<string>, maxSourceBytes: int, appConfig: array{file: string, maxBytes: int}, checker: array{maxArchiveBytes: int, skippedDirs: list<string>}, timeouts: array{buildMs: int, checkMs: int, checkerMs: int}, buildDirs: array{preview: string, live: string}, db: array{migrations: string, queries: string, maxFiles: int, maxFileBytes: int, maxTotalBytes: int}, buildFailures: list<string>, visualRefusals: list<string>} $contract */
        $contract = self::$contract ??= json_decode((string) file_get_contents(base_path('.docker/builder/contract.json')), true, flags: JSON_THROW_ON_ERROR);

        return $contract;
    }
}
