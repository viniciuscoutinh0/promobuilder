<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Routines\PruneRoutineRuns as PruneRoutineRunsAction;
use Illuminate\Console\Command;

final class PruneRoutineRuns extends Command
{
    /** @var string */
    protected $signature = 'promobuilder:prune-routine-runs';

    /** @var string */
    protected $description = 'Delete the routine runs past their retention';

    public function handle(PruneRoutineRunsAction $prune): int
    {
        $this->components->info("Deleted {$prune->handle()} old routine runs.");

        return self::SUCCESS;
    }
}
