<?php

declare(strict_types=1);

namespace FlipbookKit\Statistics;

use Illuminate\Database\ConnectionInterface;

/** Adds to the daily totals of things that are only counted: nothing is kept about who did them. */
final class Counter
{
    /** Names of one kind on one day, so that nobody can fill the table. */
    private const NAMES = 500;

    public function __construct(private readonly ConnectionInterface $database) {}

    /**
     * @param  string  $kind  "short", "search", "share", "download", "print", "quote" or "filtered"
     * @param  string  $name  which one, such as the words that were looked for
     */
    public function add(int $publication, string $kind, string $name = ''): void
    {
        if (! config('flipbook.statistics.enabled')) {
            return;
        }
        $row = ['publication_id' => $publication, 'day' => Day::today(), 'kind' => $kind, 'version_id' => 0, 'name' => mb_substr($name, 0, 100)];
        $table = fn () => $this->database->table('flipbook_daily');
        if (! $table()->where($row)->exists()) {
            if ($table()->where(array_diff_key($row, ['name' => 1]))->count() >= self::NAMES) {
                $row['name'] = '';
            }
            $table()->insertOrIgnore($row + ['count' => 0, 'seconds' => 0]);
        }
        $table()->where($row)->increment('count');
    }
}
