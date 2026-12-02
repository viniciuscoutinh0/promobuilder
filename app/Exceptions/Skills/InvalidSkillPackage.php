<?php

declare(strict_types=1);

namespace App\Exceptions\Skills;

use App\Ai\Skills\SkillPackageReader;

/**
 * A skill .zip the admin sent cannot become a catalog skill. The message is safe to show.
 */
final class InvalidSkillPackage extends SkillsException
{
    public static function unreadable(): self
    {
        return new self('Não foi possível abrir o .zip.');
    }

    public static function missingSkillFile(): self
    {
        return new self('O .zip precisa ter um SKILL.md na raiz ou numa pasta.');
    }

    public static function malformedSkillFile(string $reason): self
    {
        return new self("O SKILL.md é inválido: {$reason}");
    }

    public static function skillFileTooLarge(): self
    {
        return new self('O SKILL.md passa de '.(SkillPackageReader::MAX_BODY_BYTES / 1024).' KB.');
    }

    public static function referenceTooLarge(string $path): self
    {
        return new self("A referência {$path} passa de ".(SkillPackageReader::MAX_REFERENCE_BYTES / 1024).' KB.');
    }

    public static function tooManyReferences(): self
    {
        return new self('O .zip tem mais de '.SkillPackageReader::MAX_REFERENCES.' referências.');
    }

    public static function notText(string $path): self
    {
        return new self("O arquivo {$path} não é texto UTF-8.");
    }
}
