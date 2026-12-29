<?php

declare(strict_types=1);

namespace FlipbookKit\Console;

use FlipbookKit\Leads\Deliveries;
use FlipbookKit\Processing\FreePages;
use FlipbookKit\Processing\TaskLog;
use FlipbookKit\Statistics\Totals;
use Illuminate\Console\Command;

final class TendCommand extends Command
{
    protected $signature = 'flipbook:tend';

    protected $description = 'Send leads on, make the free pages of PDFs with a form, and add up statistics.';

    /** No run takes longer, unless a PDF is very large. */
    private const LOCK = 1800;

    public function handle(Totals $totals, Deliveries $deliveries, FreePages $pages, TaskLog $log): int
    {
        $key = $log->lock('tend', self::LOCK);
        if ($key === null) {
            $this->line('Another run is still at work.');

            return self::SUCCESS;
        }
        try {
            return $this->tend($totals, $deliveries, $pages);
        } finally {
            $log->unlock('tend', $key);
        }
    }

    private function tend(Totals $totals, Deliveries $deliveries, FreePages $pages): int
    {
        $this->line("Leads sent on: {$deliveries->run()}. PDFs with free pages made: {$pages->run()}.");
        $days = $totals->save();
        $visits = $totals->prune((int) config('flipbook.statistics.keep_days'));
        $this->line("Days added up: $days. Old visits removed: $visits.");

        return self::SUCCESS;
    }
}
