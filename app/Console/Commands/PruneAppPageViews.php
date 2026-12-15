<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Analytics\PruneAppPageViews as PruneAppPageViewsAction;
use App\Models\AppPageView;
use Illuminate\Console\Command;

final class PruneAppPageViews extends Command
{
    /** @var string */
    protected $signature = 'promobuilder:prune-app-page-views';

    /** @var string */
    protected $description = 'Roll app page views past 90 days into daily totals and delete them';

    public function handle(PruneAppPageViewsAction $prune): int
    {
        $count = $prune->handle(now(AppPageView::TIMEZONE)->toImmutable()->startOfDay());

        $this->components->info("Deleted {$count} old page views.");

        return self::SUCCESS;
    }
}
