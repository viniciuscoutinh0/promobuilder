<?php

declare(strict_types=1);

namespace App\Exceptions\AppData;

final class ColumnsNotEditable extends AppDataException
{
    /**
     * @param  list<string>  $columns
     */
    public static function named(array $columns): self
    {
        return new self('Columns not editable here: '.implode(', ', $columns).'.');
    }
}
