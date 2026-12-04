<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Admin\HouseData\DescribeNamedQuery;
use App\Exceptions\HouseData\HouseDataException;
use App\Models\NamedQuery;
use Illuminate\Console\Command;

/**
 * Describes the columns of named queries saved without them: before they were described, or while
 * their database was offline. Saving a query in the admin describes it too.
 */
final class DescribeNamedQueries extends Command
{
    protected $signature = 'promobuilder:describe-queries';

    protected $description = 'Describe the columns of named queries that have none yet, for the agent';

    public function handle(DescribeNamedQuery $describe): int
    {
        $queries = NamedQuery::query()->with('connection')->whereNull('columns')->orderBy('name')->get();
        $described = 0;

        foreach ($queries as $query) {
            try {
                $describe->handle($query);
                $described++;
            } catch (HouseDataException $exception) {
                $this->components->warn("{$query->name}: {$exception->getMessage()}");
            }
        }

        $this->components->info("Colunas descritas em {$described} de {$queries->count()} queries.");

        return self::SUCCESS;
    }
}
