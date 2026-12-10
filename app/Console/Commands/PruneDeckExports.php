<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Exports\DeckExports;
use Illuminate\Console\Command;

final class PruneDeckExports extends Command
{
    /** @var string */
    protected $signature = 'promobuilder:prune-deck-exports';

    /** @var string */
    protected $description = 'Delete the .pptx and PDF exports no download serves any more';

    public function handle(DeckExports $exports): int
    {
        $count = $exports->prune();

        $this->components->info("Deleted {$count} old deck exports.");

        return self::SUCCESS;
    }
}
