<?php

declare(strict_types=1);

namespace App\Exceptions\HouseData;

final class InvalidDataset extends HouseDataException
{
    public static function unknownSource(string $source): self
    {
        return new self("A tabela ou view \"{$source}\" não existe nessa conexão.");
    }

    /**
     * @param  list<string>  $columns
     */
    public static function unknownColumns(array $columns): self
    {
        return new self('Colunas inexistentes: '.implode(', ', $columns).'.');
    }

    public static function unknownOperator(string $operator): self
    {
        return new self("Operador desconhecido: {$operator}.");
    }
}
