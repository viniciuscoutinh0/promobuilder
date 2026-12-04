<?php

declare(strict_types=1);

namespace App\Actions\Admin\HouseData;

use App\Exceptions\HouseData\HouseDataException;
use App\Models\NamedQuery;
use App\Services\HouseData\HouseDatabase;

/**
 * Stores the columns the agent types a named query's rows with.
 */
final readonly class DescribeNamedQuery
{
    public function __construct(private HouseDatabase $database) {}

    /**
     * @throws HouseDataException when its database cannot describe the query now (offline, busy):
     *                            the columns stay unknown and the agent reads them from the first rows.
     */
    public function handle(NamedQuery $query): void
    {
        $query->update(['columns' => $this->database->describeQuery($query->loadMissing('connection')->connection, $query->sql, $query->parameters)]);
    }
}
