<?php

declare(strict_types=1);

namespace App\Data\Skills;

/**
 * What a skill .zip holds, before the admin reviews and saves it.
 */
final readonly class SkillPackageData
{
    /**
     * @param  list<SkillReferenceData>  $references  Sorted by path.
     * @param  list<string>  $ignored  Files left out: not a SkillPackageLimits reference path.
     */
    public function __construct(
        public string $name,
        public string $title,
        public string $description,
        public string $body,
        public array $references,
        public array $ignored,
    ) {}
}
