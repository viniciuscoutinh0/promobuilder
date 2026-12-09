<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Decks\RunDueDeckSchedules;
use Illuminate\Console\Command;

final class RunDeckSchedules extends Command
{
    /** @var string */
    protected $signature = 'promobuilder:run-deck-schedules';

    /** @var string */
    protected $description = 'Start the scheduled deck deliveries whose time came';

    public function handle(RunDueDeckSchedules $run): int
    {
        $count = $run->handle();

        $this->components->info("Started {$count} deck deliveries.");

        return self::SUCCESS;
    }
}
