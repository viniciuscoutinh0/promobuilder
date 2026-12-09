<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Exports\PruneDeckExports as PruneDeckExportsAction;
use Illuminate\Console\Command;

final class PruneDeckExports extends Command
{
    /** @var string */
    protected $signature = 'promobuilder:prune-deck-exports';

    /** @var string */
    protected $description = 'Delete .pptx and PDF exports past the five minutes they are kept';

    public function handle(PruneDeckExportsAction $prune): int
    {
        $count = $prune->handle();

        $this->components->info("Deleted {$count} old deck exports.");

        return self::SUCCESS;
    }
}
