<?php

declare(strict_types=1);

namespace App\Services\Builder;

/**
 * What the platform and the builder agree on, read from the file the builder ships with
 * (.docker/builder/contract.json): one copy for both sides instead of two that drift.
 */
final class BuilderContract
{
    /** @var array{publicIdPattern: string, buildConfigPattern: string, platformFiles: list<string>, buildFailures: list<string>, visualRefusals: list<string>}|null */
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
     * Files the builder always replaces with the platform's copy (SDK, its fake, test types).
     *
     * @return list<string>
     */
    public static function platformFiles(): array
    {
        return self::contract()['platformFiles'];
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
     * @return array{publicIdPattern: string, buildConfigPattern: string, platformFiles: list<string>, buildFailures: list<string>, visualRefusals: list<string>}
     */
    private static function contract(): array
    {
        /** @var array{publicIdPattern: string, buildConfigPattern: string, platformFiles: list<string>, buildFailures: list<string>, visualRefusals: list<string>} $contract */
        $contract = self::$contract ??= json_decode((string) file_get_contents(base_path('.docker/builder/contract.json')), true, flags: JSON_THROW_ON_ERROR);

        return $contract;
    }
}
