<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a routine reads its rows (ADR 0022); the value is the key in "read".
 */
enum RoutineSource: string
{
    case Table = 'table';
    /** A query of the app's db/queries. */
    case Query = 'query';
    case Dataset = 'dataset';
    /** A named query of the company data. */
    case CompanyQuery = 'companyQuery';

    public function takesWhere(): bool
    {
        return $this === self::Table || $this === self::Dataset;
    }

    public function takesParams(): bool
    {
        return ! $this->takesWhere();
    }
}
