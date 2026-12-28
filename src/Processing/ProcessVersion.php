<?php

declare(strict_types=1);

namespace FlipbookKit\Processing;

use FlipbookKit\Models\Version;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/** Runs one step, then queues the next, so that no job runs for long. */
final class ProcessVersion implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    /** High, because a job that finds the version busy goes back to the queue. */
    public int $tries = 50;

    public function __construct(public readonly int $versionId, public int $timeout) {}

    public function handle(Processor $processor): void
    {
        $version = Version::query()->find($this->versionId);
        if ($version === null) {
            return;
        }
        // Busy also happens when the queue hands out a long job twice, or after
        // a crash. Waiting covers both: the claim runs out.
        match ($processor->runNext($version)) {
            RunResult::Advanced => $processor->submit($version),
            RunResult::Busy => $this->release(120),
            default => null,
        };
    }
}
