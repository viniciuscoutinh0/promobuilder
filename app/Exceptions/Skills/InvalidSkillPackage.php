<?php

declare(strict_types=1);

namespace App\Exceptions\Skills;

use App\Enums\SkillPackageProblem;

/**
 * A skill .zip the admin sent cannot become a catalog skill. The boundary shows `problem->label($detail)`.
 */
final class InvalidSkillPackage extends SkillsException
{
    private function __construct(
        string $message,
        public readonly SkillPackageProblem $problem,
        public readonly ?string $detail = null,
    ) {
        parent::__construct($message);
    }

    public static function unreadable(): self
    {
        return new self('The skill package is not a readable zip.', SkillPackageProblem::Unreadable);
    }

    public static function missingSkillFile(): self
    {
        return new self('The skill package has no SKILL.md at its root or in one folder.', SkillPackageProblem::MissingSkillFile);
    }

    public static function malformedSkillFile(string $reason): self
    {
        return new self("The skill package's SKILL.md is malformed: {$reason}", SkillPackageProblem::MalformedSkillFile, $reason);
    }

    public static function declaresTypes(): self
    {
        return new self("The skill package's SKILL.md names project kinds in \"types\", which only platform skills may.", SkillPackageProblem::DeclaresTypes);
    }

    public static function skillFileTooLarge(): self
    {
        return new self("The skill package's SKILL.md is over the size limit.", SkillPackageProblem::SkillFileTooLarge, 'SKILL.md');
    }

    public static function referenceTooLarge(string $path): self
    {
        return new self("The skill package's reference [{$path}] is over the size limit.", SkillPackageProblem::ReferenceTooLarge, $path);
    }

    public static function tooManyReferences(): self
    {
        return new self('The skill package has too many references.', SkillPackageProblem::TooManyReferences);
    }

    public static function notText(string $path): self
    {
        return new self("The skill package's file [{$path}] is not UTF-8 text.", SkillPackageProblem::NotText, $path);
    }
}
