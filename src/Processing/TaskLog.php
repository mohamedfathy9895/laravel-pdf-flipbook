<?php

declare(strict_types=1);

namespace FlipbookKit\Processing;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

/** Remembers when cron and the queue worker last ran, and keeps cron runs from overlapping. */
final class TaskLog
{
    public const CRON = 'cron';

    public const WORKER = 'worker';

    public function __construct(private readonly ConnectionInterface $database) {}

    public function ran(string $task): void
    {
        $this->row($task)->update(['last_run_at' => now()->getTimestamp()]);
    }

    /** Unix time, or null when it never ran. */
    public function lastRun(string $task): ?int
    {
        $time = $this->database->table('flipbook_tasks')->where('name', $task)->value('last_run_at');

        return $time === null ? null : (int) $time;
    }

    /** @return string|null a key for keep() and unlock(), or null when another run holds the lock */
    public function lock(string $task, int $seconds): ?string
    {
        $key = bin2hex(random_bytes(16));
        $now = now()->getTimestamp();
        $locked = $this->row($task)
            ->where(fn (Builder $q) => $q->whereNull('claimed_until')->orWhere('claimed_until', '<', $now))
            ->update(['claim' => $key, 'claimed_until' => $now + $seconds]);

        return $locked === 1 ? $key : null;
    }

    public function keep(string $task, string $key, int $seconds): void
    {
        $this->row($task)->where('claim', $key)->update(['claimed_until' => now()->getTimestamp() + $seconds]);
    }

    public function unlock(string $task, string $key): void
    {
        $this->row($task)->where('claim', $key)->update(['claim' => null, 'claimed_until' => null]);
    }

    private function row(string $task): Builder
    {
        $this->database->table('flipbook_tasks')->insertOrIgnore(['name' => $task]);

        return $this->database->table('flipbook_tasks')->where('name', $task);
    }
}
