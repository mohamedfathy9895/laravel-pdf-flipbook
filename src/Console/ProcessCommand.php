<?php

declare(strict_types=1);

namespace FlipbookKit\Console;

use FlipbookKit\Processing\Processor;
use FlipbookKit\Processing\RunResult;
use FlipbookKit\Processing\TaskLog;
use Illuminate\Console\Command;

final class ProcessCommand extends Command
{
    protected $signature = 'flipbook:process
        {--max-time= : Start no new step after this many seconds}';

    protected $description = 'Process uploaded PDFs, then stop. Made to be run by cron.';

    public function handle(Processor $processor, TaskLog $tasks): int
    {
        $limit = $this->option('max-time') ?? config('flipbook.processing.seconds');
        if (! is_numeric($limit) || $limit < 0) {
            $this->error('--max-time must be a number of seconds.');

            return self::INVALID;
        }

        $tasks->ran(TaskLog::CRON);
        $key = $tasks->lock(TaskLog::CRON, $processor->seconds);
        if ($key === null) {
            $this->line('Another run is still working.');

            return self::SUCCESS;
        }
        $start = hrtime(true);
        try {
            // One step is always run, so that work goes on however short the time is.
            while (($version = $processor->nextWaiting()) !== null) {
                $step = $version->step->value ?? 'finish';
                $tasks->keep(TaskLog::CRON, $key, $processor->seconds);
                $result = $processor->runNext($version);
                $this->line("Version {$version->id}, $step: ".match ($result) {
                    RunResult::Failed => 'failed. '.$version->errorMessage(),
                    RunResult::Busy, RunResult::Idle => 'taken by another process.',
                    RunResult::Finished => 'done. Ready to read.',
                    RunResult::Advanced => 'done.',
                });
                if ((hrtime(true) - $start) / 1e9 >= (float) $limit) {
                    break;
                }
            }
        } finally {
            $tasks->unlock(TaskLog::CRON, $key);
        }

        return self::SUCCESS;
    }
}
