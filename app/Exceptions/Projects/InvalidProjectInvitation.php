<?php

declare(strict_types=1);

namespace App\Exceptions\Projects;

final class InvalidProjectInvitation extends ProjectException
{
    /**
     * @param  list<string>  $domains
     */
    public static function domain(array $domains): self
    {
        return new self('Só e-mails da empresa ('.implode(', ', $domains).').');
    }
}
