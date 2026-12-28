<?php

declare(strict_types=1);

namespace FlipbookKit\Processing;

use FlipbookKit\Articles\Relocator;
use FlipbookKit\Events\ProcessingFailed;
use FlipbookKit\Events\PublicationProcessed;
use FlipbookKit\Limits\PdfRejected;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Version;
use FlipbookKit\Models\VersionStatus;
use FlipbookKit\Storage\VersionFiles;
use Illuminate\Contracts\Bus\Dispatcher as Bus;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Events\Dispatcher as Events;
use Throwable;

/**
 * Takes versions through the steps, one step per call. The database says what
 * is to be done, so cron, queue workers and a mix of both can work side by side.
 */
final class Processor
{
    /** A step that never came to an end this often is given up. */
    public const MAX_ATTEMPTS = 3;

    /** @param int $seconds longer than any step can take */
    public function __construct(
        private readonly Steps $steps,
        private readonly Bus $bus,
        private readonly Events $events,
        private readonly ExceptionHandler $errors,
        private readonly VersionFiles $files,
        private readonly Relocator $relocator,
        public readonly int $seconds,
        private readonly bool $queued = false,
        private readonly ?string $connection = null,
        private readonly ?string $queue = null,
    ) {}

    /** Call this once for a new version. With cron there is nothing to do: the next run finds it. */
    public function submit(Version $version): void
    {
        if ($this->queued) {
            $this->bus->dispatch((new ProcessVersion($version->id, $this->seconds))
                ->onConnection($this->connection)->onQueue($this->queue)->afterCommit());
        }
    }

    /** Starts again at the step that failed. False when the version has not failed. */
    public function retry(Version $version): bool
    {
        return $this->resume($version, $version->fresh()?->step);
    }

    /** Goes on without the step that failed, where that is possible. */
    public function skip(Version $version): bool
    {
        $step = $version->fresh()?->step;

        return $step !== null && $step->optional() && $this->resume($version, $step->next(), $step);
    }

    /** The version that has waited longest, or null. */
    public function nextWaiting(): ?Version
    {
        return Claim::free()->orderBy('id')->first();
    }

    /** Runs the next step of a version. Failures are saved on the version, not thrown. */
    public function runNext(Version $version): RunResult
    {
        $claim = Claim::take($version, $this->seconds);
        if ($claim === null) {
            $status = $version->fresh()?->status;

            return in_array($status, [VersionStatus::Pending, VersionStatus::Processing], true) ? RunResult::Busy : RunResult::Idle;
        }
        $step = $version->step;
        try {
            if ($version->attempts > self::MAX_ATTEMPTS) {
                throw new StepFailed('interrupted', 'The step was started '.self::MAX_ATTEMPTS.' times and never ended.');
            }
            $changes = $step === null ? [] : $this->steps->run($step, $version, $claim);
            $next = $step?->next();
            if ($next !== null) {
                $claim->release($changes + ['step' => $next, 'progress' => $next->startsAt(), 'attempts' => 0]);

                return RunResult::Advanced;
            }
            $this->finish($version, $claim, $changes);
            // Settles the articles whose pages are where they were. If it fails, the dashboard does it.
            $this->quietly(fn (): array => $this->relocator->suggest($version->publication()->firstOrFail()));
        } catch (ClaimLost) {
            $this->clearDeleted($version);

            return RunResult::Busy;
        } catch (Throwable $e) {
            return $this->fail($version, $claim, $step, $e);
        }
        $this->tell(new PublicationProcessed($version));

        return RunResult::Finished;
    }

    /** @param array<string, mixed> $changes */
    private function finish(Version $version, Claim $claim, array $changes): void
    {
        $version->getConnection()->transaction(function () use ($version, $claim, $changes): void {
            $claim->release($changes + ['status' => VersionStatus::Ready, 'step' => null, 'progress' => 100, 'attempts' => 0]);

            // An older version that is done late must not replace a newer one.
            $publication = Publication::query()->lockForUpdate()->findOrFail($version->publication_id);
            if (($publication->currentVersion->number ?? 0) < $version->number) {
                $publication->putOnline($version);
            }
        });
    }

    private function fail(Version $version, Claim $claim, ?Step $step, Throwable $e): RunResult
    {
        [$code, $details] = match (true) {
            $e instanceof PdfRejected => ['rejections.'.$e->reason->value, $e->details],
            $e instanceof StepFailed => ['processing.'.$e->reason, []],
            default => ['processing.'.($step->value ?? 'finish'), []],
        };
        if (! $e instanceof PdfRejected && ! $e instanceof StepFailed) {
            $this->errors->report($e);
        }
        // A save that was rolled back leaves the model ahead of the database.
        $saved = $version->fresh();
        if ($saved === null) {
            $this->files->remove($version);

            return RunResult::Busy;
        }
        $version->setRawAttributes($saved->getAttributes(), true);
        try {
            $claim->release([
                'status' => VersionStatus::Failed, 'step' => $step, 'error_code' => $code, 'error_details' => $details,
                'error_log' => mb_substr(str_replace("\0", '', mb_scrub($e->getMessage())), 0, 2000),
            ]);
        } catch (ClaimLost) {
            return RunResult::Busy;
        }
        $this->tell(new ProcessingFailed($version));

        return RunResult::Failed;
    }

    private function resume(Version $version, ?Step $step, ?Step $skipped = null): bool
    {
        $changed = Version::query()->whereKey($version->id)->where('status', VersionStatus::Failed->value)->update([
            'status' => VersionStatus::Pending->value, 'step' => $step?->value, 'attempts' => 0,
            'error_code' => null, 'error_details' => null, 'error_log' => null,
        ]);
        if ($changed !== 1) {
            return false;
        }
        if ($skipped === Step::Text) {
            // Half of the text would make search look complete when it is not.
            $version->pages()->delete();
        }
        $version->refresh();
        $this->submit($version);

        return true;
    }

    /** A step may have saved a file after the publisher deleted the version. */
    private function clearDeleted(Version $version): void
    {
        if (! Version::query()->whereKey($version->id)->exists()) {
            $this->files->remove($version);
        }
    }

    /** A listener of the site that fails must not stop the processing. */
    private function tell(object $event): void
    {
        $this->quietly(fn () => $this->events->dispatch($event));
    }

    private function quietly(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            $this->errors->report($e);
        }
    }
}
