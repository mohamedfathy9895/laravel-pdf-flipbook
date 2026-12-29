<?php

declare(strict_types=1);

namespace FlipbookKit\Console;

use FlipbookKit\Statistics\Totals;
use Illuminate\Console\Command;

final class TendCommand extends Command
{
    protected $signature = 'flipbook:tend';

    protected $description = 'Add up the statistics of days that are over, and remove old visits.';

    public function handle(Totals $totals): int
    {
        $days = $totals->save();
        $visits = $totals->prune((int) config('flipbook.statistics.keep_days'));
        $this->line("Days added up: $days. Old visits removed: $visits.");

        return self::SUCCESS;
    }
}
