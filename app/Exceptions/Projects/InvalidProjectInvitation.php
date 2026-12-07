<?php

declare(strict_types=1);

namespace App\Exceptions\Projects;

/**
 * An invitation the owner can fix; the message is shown to them as is.
 */
final class InvalidProjectInvitation extends ProjectException
{
    public static function owner(): self
    {
        return new self('O dono já tem o projeto.');
    }

    /**
     * @param  list<string>  $domains
     */
    public static function domain(array $domains): self
    {
        return new self('Só e-mails da empresa ('.implode(', ', $domains).').');
    }
}
