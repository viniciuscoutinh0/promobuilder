<?php

declare(strict_types=1);

namespace App\Exceptions\HouseData;

use App\Enums\SqlReadViolation;

final class InvalidNamedQuery extends HouseDataException
{
    /**
     * @param  list<string>  $missing  Placeholders with no declared parameter.
     * @param  list<string>  $unused  Declared parameters the SQL does not use.
     */
    private function __construct(
        string $message,
        public readonly ?SqlReadViolation $violation = null,
        public readonly ?string $keyword = null,
        public readonly array $missing = [],
        public readonly array $unused = [],
    ) {
        parent::__construct($message);
    }

    public static function notARead(SqlReadViolation $violation, ?string $keyword = null): self
    {
        $detail = $keyword === null ? $violation->name : "{$violation->name} ({$keyword})";

        return new self("The query must be a single read (SELECT or WITH): {$detail}.", $violation, $keyword);
    }

    /**
     * @param  list<string>  $missing
     * @param  list<string>  $unused
     */
    public static function parameterMismatch(array $missing, array $unused): self
    {
        return new self(
            'The parameters do not match the placeholders. Missing: '.implode(', ', $missing).'. Unused: '.implode(', ', $unused).'.',
            missing: $missing,
            unused: $unused,
        );
    }
}
