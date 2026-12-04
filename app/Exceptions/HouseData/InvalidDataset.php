<?php

declare(strict_types=1);

namespace App\Exceptions\HouseData;

final class InvalidDataset extends HouseDataException
{
    /**
     * @param  list<string>  $columns  Unknown columns, for unknownColumns().
     */
    private function __construct(string $message, public readonly ?string $source = null, public readonly array $columns = [])
    {
        parent::__construct($message);
    }

    public static function unknownSource(string $source): self
    {
        return new self("Table or view \"{$source}\" does not exist on this connection.", source: $source);
    }

    /**
     * @param  list<string>  $columns
     */
    public static function unknownColumns(array $columns): self
    {
        return new self('Unknown columns: '.implode(', ', $columns).'.', columns: $columns);
    }
}
