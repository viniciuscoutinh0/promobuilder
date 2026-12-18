<?php

declare(strict_types=1);

namespace App\Exceptions\Projects;

/**
 * Only a presentation reads another project, and only an app (ADR 0025).
 */
final class InvalidSourceApp extends ProjectException
{
    public static function notDeck(): self
    {
        return new self('Only a presentation is made from an app.');
    }

    public static function notApp(): self
    {
        return new self('A presentation is made from an app, never from another presentation.');
    }
}
