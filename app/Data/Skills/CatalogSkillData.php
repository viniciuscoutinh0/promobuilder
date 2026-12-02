<?php

declare(strict_types=1);

namespace App\Data\Skills;

/**
 * A catalog skill as the admin saves it.
 */
final readonly class CatalogSkillData
{
    /**
     * @param  list<SkillReferenceData>  $references
     * @param  list<int>  $groupIds  Groups that may use it; empty means everyone.
     */
    public function __construct(
        public string $name,
        public string $title,
        public string $description,
        public string $body,
        public array $references,
        public array $groupIds,
        public bool $isActive,
    ) {}
}
