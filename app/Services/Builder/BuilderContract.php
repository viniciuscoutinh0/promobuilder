<?php

declare(strict_types=1);

namespace App\Services\Builder;

/**
 * What the platform and the builder agree on, read from the file the builder ships with
 * (.docker/builder/contract.json): one copy for both sides instead of two that drift.
 */
final class BuilderContract
{
    /** @var array{publicIdPattern: string, buildConfigPattern: string, platformFiles: list<string>, maxSourceBytes: int, db: array{migrations: string, queries: string, maxFiles: int, maxFileBytes: int}, buildFailures: list<string>, visualRefusals: list<string>}|null */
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
     * @return array{publicIdPattern: string, buildConfigPattern: string, platformFiles: list<string>, maxSourceBytes: int, db: array{migrations: string, queries: string, maxFiles: int, maxFileBytes: int}, buildFailures: list<string>, visualRefusals: list<string>}
     */
    private static function contract(): array
    {
        /** @var array{publicIdPattern: string, buildConfigPattern: string, platformFiles: list<string>, maxSourceBytes: int, db: array{migrations: string, queries: string, maxFiles: int, maxFileBytes: int}, buildFailures: list<string>, visualRefusals: list<string>} $contract */
        $contract = self::$contract ??= json_decode((string) file_get_contents(base_path('.docker/builder/contract.json')), true, flags: JSON_THROW_ON_ERROR);

        return $contract;
    }
}
