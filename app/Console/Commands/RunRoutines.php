<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Routines\RunDueRoutines;
use Illuminate\Console\Command;

final class RunRoutines extends Command
{
    /** @var string */
    protected $signature = 'promobuilder:run-routines';

    /** @var string */
    protected $description = 'Start the app routines whose time came';

    public function handle(RunDueRoutines $run): int
    {
        $this->components->info("Started {$run->handle()} routines.");

        return self::SUCCESS;
    }
}
