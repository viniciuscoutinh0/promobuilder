<?php

declare(strict_types=1);

namespace App\Exceptions\HouseData;

final class InvalidNamedQuery extends HouseDataException
{
    public static function notARead(string $reason): self
    {
        return new self("A query precisa ser uma única leitura (SELECT ou WITH): {$reason}.");
    }

    /**
     * @param  list<string>  $missing
     * @param  list<string>  $unused
     */
    public static function parameterMismatch(array $missing, array $unused): self
    {
        $parts = [];

        if ($missing !== []) {
            $parts[] = 'parâmetros sem cadastro: '.implode(', ', $missing);
        }

        if ($unused !== []) {
            $parts[] = 'parâmetros não usados no SQL: '.implode(', ', $unused);
        }

        return new self(ucfirst(implode('; ', $parts)).'.');
    }
}
