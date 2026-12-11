<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Publishing\PruneBuilds as PruneBuildsAction;
use Illuminate\Console\Command;

final class PruneBuilds extends Command
{
    /** @var string */
    protected $signature = 'promobuilder:prune-builds';

    /** @var string */
    protected $description = 'Delete the build folders of versions no host serves and nobody can publish any more';

    public function handle(PruneBuildsAction $prune): int
    {
        $count = $prune->handle();

        $this->components->info("Deleted {$count} old build folders.");

        return self::SUCCESS;
    }
}
