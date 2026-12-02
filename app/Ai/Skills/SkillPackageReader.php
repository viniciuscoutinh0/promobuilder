<?php

declare(strict_types=1);

namespace App\Ai\Skills;

use App\Data\Skills\SkillPackageData;
use App\Data\Skills\SkillReferenceData;
use App\Exceptions\Agent\MalformedSkillMarkdown;
use App\Exceptions\Skills\InvalidSkillPackage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Reads a skill .zip (SKILL.md plus optional references/) into a package the admin reviews (ADR 0008).
 * SKILL.md may sit at the root or inside one folder, as when a skill folder is zipped.
 */
final readonly class SkillPackageReader
{
    public const int MAX_BODY_BYTES = 20 * 1024;

    public const int MAX_REFERENCE_BYTES = 50 * 1024;

    public const int MAX_REFERENCES = 20;

    /** A reference path the form also accepts: under references/, plain ASCII name, .md or .txt. */
    public const string REFERENCE_PATH = '/\Areferences\/[A-Za-z0-9._\/-]+\.(md|txt)\z/';

    public function __construct(private SkillMarkdown $markdown) {}

    /**
     * @throws InvalidSkillPackage
     */
    public function read(string $path): SkillPackageData
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw InvalidSkillPackage::unreadable();
        }

        try {
            return $this->package($zip);
        } finally {
            $zip->close();
        }
    }

    private function package(ZipArchive $zip): SkillPackageData
    {
        $entries = $this->entries($zip);
        $root = $this->root(array_keys($entries));
        $references = [];
        $ignored = [];

        foreach ($entries as $name => $index) {
            $relative = Str::after($name, $root);

            if ($relative === 'SKILL.md' && str_starts_with($name, $root)) {
                continue;
            }

            if (! str_starts_with($name, $root) || ! $this->isReference($relative)) {
                $ignored[] = $name;

                continue;
            }

            if (count($references) === self::MAX_REFERENCES) {
                throw InvalidSkillPackage::tooManyReferences();
            }

            $references[] = new SkillReferenceData($relative, $this->text($zip, $index, $relative, self::MAX_REFERENCE_BYTES, fn (): InvalidSkillPackage => InvalidSkillPackage::referenceTooLarge($relative)));
        }

        $skill = $this->skill($this->text($zip, $entries[$root.'SKILL.md'], 'SKILL.md', self::MAX_BODY_BYTES, InvalidSkillPackage::skillFileTooLarge(...)));
        usort($references, fn (SkillReferenceData $a, SkillReferenceData $b): int => strcmp($a->path, $b->path));

        return new SkillPackageData(
            name: $skill['name'],
            title: $skill['title'] ?? Str::headline($skill['name']),
            description: $skill['description'],
            body: $skill['body'],
            references: $references,
            ignored: $ignored,
        );
    }

    /**
     * Files in the archive, by name. Folders and macOS metadata are skipped.
     *
     * @return array<string, int>
     */
    private function entries(ZipArchive $zip): array
    {
        $entries = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);

            if (str_ends_with($name, '/') || str_starts_with($name, '__MACOSX/') || str_starts_with(basename($name), '.')) {
                continue;
            }

            $entries[$name] = $index;
        }

        return $entries;
    }

    /**
     * The folder that holds SKILL.md: '' at the root, or 'name/' when a folder was zipped.
     *
     * @param  list<string>  $names
     */
    private function root(array $names): string
    {
        if (in_array('SKILL.md', $names, true)) {
            return '';
        }

        foreach ($names as $name) {
            if (preg_match('#\A[^/]+/SKILL\.md\z#', $name)) {
                return dirname($name).'/';
            }
        }

        throw InvalidSkillPackage::missingSkillFile();
    }

    private function isReference(string $relative): bool
    {
        return preg_match(self::REFERENCE_PATH, $relative) === 1 && ! str_contains($relative, '..');
    }

    /**
     * @param  callable(): InvalidSkillPackage  $tooLarge
     */
    private function text(ZipArchive $zip, int $index, string $path, int $maxBytes, callable $tooLarge): string
    {
        // Check the declared size before reading, so a zip bomb never gets unpacked; the declared size can
        // lie, so what was read decides too.
        if ((int) ($zip->statIndex($index)['size'] ?? 0) > $maxBytes) {
            throw $tooLarge();
        }

        $contents = $zip->getFromIndex($index, $maxBytes + 1);

        if (is_string($contents) && strlen($contents) > $maxBytes) {
            throw $tooLarge();
        }

        if (! is_string($contents) || ! mb_check_encoding($contents, 'UTF-8')) {
            throw InvalidSkillPackage::notText($path);
        }

        return $contents;
    }

    /**
     * @return array{name: string, description: string, title: ?string, body: string}
     */
    private function skill(string $contents): array
    {
        try {
            return $this->markdown->parse($contents);
        } catch (MalformedSkillMarkdown $exception) {
            throw InvalidSkillPackage::malformedSkillFile($exception->getMessage());
        }
    }
}
