<?php

declare(strict_types=1);

namespace App\Exceptions\Publishing;

/**
 * Publishing would run migrations that remove tables or columns from production.
 */
final class PublishNeedsConfirmation extends PublishingException
{
    /**
     * @param  list<string>  $statements
     */
    public function __construct(public readonly array $statements)
    {
        parent::__construct('Publishing removes data from production: '.implode('; ', $statements));
    }
}
