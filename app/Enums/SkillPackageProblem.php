<?php

declare(strict_types=1);

namespace App\Enums;

use App\Services\Skills\SkillPackageLimits;

/**
 * Why a skill .zip cannot become a catalog skill. The label is what the admin reads.
 */
enum SkillPackageProblem: string
{
    case Unreadable = 'unreadable';
    case MissingSkillFile = 'missing_skill_file';
    case MalformedSkillFile = 'malformed_skill_file';
    case DeclaresTypes = 'declares_types';
    case SkillFileTooLarge = 'skill_file_too_large';
    case ReferenceTooLarge = 'reference_too_large';
    case TooManyReferences = 'too_many_references';
    case NotText = 'not_text';

    /**
     * @param  string|null  $detail  the file at fault, or the parser's reason for a malformed SKILL.md
     */
    public function label(?string $detail = null): string
    {
        return match ($this) {
            self::Unreadable => 'Não foi possível abrir o .zip.',
            self::MissingSkillFile => 'O .zip precisa ter um SKILL.md na raiz ou numa pasta.',
            self::MalformedSkillFile => 'O SKILL.md precisa começar com um bloco --- com name e description, e ter instruções depois dele.',
            self::DeclaresTypes => 'O SKILL.md não pode ter "types": uma skill do catálogo vale para apps e apresentações.',
            self::SkillFileTooLarge => 'O SKILL.md passa de '.(SkillPackageLimits::kilobytes(SkillPackageLimits::MAX_BODY_BYTES)).' KB.',
            self::ReferenceTooLarge => "A referência {$detail} passa de ".(SkillPackageLimits::kilobytes(SkillPackageLimits::MAX_REFERENCE_BYTES)).' KB.',
            self::TooManyReferences => 'O .zip tem mais de '.SkillPackageLimits::MAX_REFERENCES.' referências.',
            self::NotText => "O arquivo {$detail} não é texto UTF-8.",
        };
    }
}
