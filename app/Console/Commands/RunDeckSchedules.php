<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Decks\FailLostDeckDeliveries;
use App\Actions\Decks\RunDueDeckSchedules;
use Illuminate\Console\Command;

final class RunDeckSchedules extends Command
{
    /** @var string */
    protected $signature = 'promobuilder:run-deck-schedules';

    /** @var string */
    protected $description = 'Fail the lost deck deliveries and start the scheduled ones whose time came';

    public function handle(FailLostDeckDeliveries $failLost, RunDueDeckSchedules $run): int
    {
        $lost = $failLost->handle();
        $started = $run->handle();

        $this->components->info("Started {$started} deck deliveries, failed {$lost} lost ones.");

        return self::SUCCESS;
    }
}
