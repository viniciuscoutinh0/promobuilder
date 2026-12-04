<?php

declare(strict_types=1);

namespace App\Services\Skills;

/**
 * What a catalog skill may hold (ADR 0008), whether it comes from a .zip (SkillPackageReader) or the
 * admin form (CatalogSkillForm). Sizes count bytes, the same on both paths, so pt-BR accents weigh
 * the same in the form and in the .zip.
 */
final readonly class SkillPackageLimits
{
    public const int MAX_PACKAGE_KB = 1024;

    public const int MAX_BODY_BYTES = 20 * 1024;

    public const int MAX_REFERENCE_BYTES = 50 * 1024;

    public const int MAX_REFERENCES = 20;

    public const string NAME = '/\A[a-z0-9]+(-[a-z0-9]+)*\z/';

    /** The reference paths accepted, as the admin reads it. */
    public const string REFERENCE_PATH_FORMAT = 'references/nome.md ou references/nome.txt';

    private const string REFERENCE_PATH = '/\Areferences\/[A-Za-z0-9._\/-]+\.(md|txt)\z/';

    /**
     * A plain ASCII .md or .txt under references/, never climbing out of it.
     */
    public static function isReferencePath(string $path): bool
    {
        return preg_match(self::REFERENCE_PATH, $path) === 1 && ! str_contains($path, '..');
    }

    public static function kilobytes(int $bytes): int
    {
        return intdiv($bytes, 1024);
    }
}
