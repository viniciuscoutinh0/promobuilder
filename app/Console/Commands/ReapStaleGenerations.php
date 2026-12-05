<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Chat\FailStaleGenerations;
use Illuminate\Console\Command;

final class ReapStaleGenerations extends Command
{
    /** @var string */
    protected $signature = 'promobuilder:reap-stale-generations {--minutes= : Age after which a running answer is considered dead (default: past the timeout of the job)}';

    /** @var string */
    protected $description = 'Fail chat answers whose generation job died';

    public function handle(FailStaleGenerations $failStaleGenerations): int
    {
        $minutes = (int) ($this->option('minutes') ?? FailStaleGenerations::DEAD_AFTER_MINUTES);

        if ($minutes < 1) {
            $this->components->error('--minutes must be at least 1.');

            return self::FAILURE;
        }

        $count = $failStaleGenerations->handle($minutes);

        $this->components->info("Failed {$count} stale answers.");

        return self::SUCCESS;
    }
}
