<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Apps\Emails\PruneEmailSends as PruneEmailSendsAction;
use Illuminate\Console\Command;

final class PruneEmailSends extends Command
{
    /** @var string */
    protected $signature = 'promobuilder:prune-email-sends';

    /** @var string */
    protected $description = 'Delete app email log entries past their retention and attachments left by lost jobs';

    public function handle(PruneEmailSendsAction $prune): int
    {
        $count = $prune->handle();

        $this->components->info("Deleted {$count} old email log entries.");

        return self::SUCCESS;
    }
}
