<?php

declare(strict_types=1);

namespace FlipbookKit\Statistics;

use FlipbookKit\Models\Article;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Visit;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

/**
 * Adds up visits. Days that are over are saved in flipbook_daily, and those that
 * are not are added up when somebody looks, by the same code.
 */
final class Totals
{
    /** Made from visits. The others are counted at once: see Counter. */
    private const KINDS = ['visits', 'readers', 'page', 'last', 'article', 'referrer'];

    /** An article was read when one of its pages was seen for so many seconds. */
    private const READ = 5;

    public function __construct(private readonly ConnectionInterface $database) {}

    /** Saves the totals of all days that can no longer change. Can be repeated at any time. */
    public function save(): int
    {
        $over = Day::of(now()->getTimestamp() - Visit::LONGEST);
        $days = Visit::query()->where('totalled', false)->where('day', '<', $over)->distinct()->toBase()->get(['publication_id', 'day']);
        foreach ($days as $day) {
            $this->database->transaction(function () use ($day): void {
                $where = ['publication_id' => $day->publication_id, 'day' => $day->day];
                $rows = $this->add((int) $day->publication_id, $day->day);
                $this->database->table('flipbook_daily')->where($where)->whereIn('kind', self::KINDS)->delete();
                foreach (array_chunk($rows, 100) as $some) {
                    $this->database->table('flipbook_daily')->insert($some);
                }
                Visit::query()->where($where)->update(['totalled' => true]);
            });
        }

        return $days->count();
    }

    /** Removes visits that are older than the site keeps them, never one that is not in the totals. */
    public function prune(int $days): int
    {
        $count = 0;
        $old = Visit::query()->where('totalled', true)->where('day', '<', Day::ago(max(1, $days)));
        // A few at a time, so that readers do not have to wait.
        while (($ids = $old->clone()->limit(500)->pluck('id'))->isNotEmpty()) {
            $count += Visit::query()->whereKey($ids)->delete();
        }
        $this->database->table('flipbook_tasks')->where('name', 'like', 'secret:%')->where('name', '<', 'secret:'.Day::ago(1))->delete();

        return $count;
    }

    /**
     * @return array<string, list<array{name: string, version_id: int, count: int, seconds: int}>> by kind, the most frequent first
     */
    public function between(Publication $publication, string $from, string $to): array
    {
        $sums = [];
        $add = static function (object|array $row) use (&$sums): void {
            $row = (array) $row;
            $key = $row['kind'].'|'.$row['version_id'].'|'.$row['name'];
            $sums[$key] ??= ['kind' => $row['kind'], 'name' => (string) $row['name'], 'version_id' => (int) $row['version_id'], 'count' => 0, 'seconds' => 0];
            $sums[$key]['count'] += (int) $row['count'];
            $sums[$key]['seconds'] += (int) $row['seconds'];
        };
        $this->saved($publication, $from, $to)->groupBy('kind', 'version_id', 'name')
            ->get(['kind', 'version_id', 'name', $this->database->raw('sum(count) as count'), $this->database->raw('sum(seconds) as seconds')])->each($add);
        foreach ($this->open($publication, $from, $to) as $day) {
            array_walk($day, static fn (array $row) => $add($row));
        }
        usort($sums, static fn (array $a, array $b): int => [$b['count'], $b['seconds'], $a['name']] <=> [$a['count'], $a['seconds'], $b['name']]);
        $kinds = [];
        foreach ($sums as $row) {
            $kinds[$row['kind']][] = array_diff_key($row, ['kind' => 1]);
        }

        return $kinds;
    }

    /** @return array<string, array{visits: int, readers: int, seconds: int}> every day, also those without a visit */
    public function days(Publication $publication, string $from, string $to): array
    {
        $days = [];
        for ($day = $from; $day <= $to; $day = date('Y-m-d', strtotime("$day 12:00 UTC +1 day"))) {
            $days[$day] = ['visits' => 0, 'readers' => 0, 'seconds' => 0];
        }
        $add = static function (object|array $row) use (&$days): void {
            $row = (array) $row;
            if (in_array($row['kind'], ['visits', 'readers'], true) && isset($days[$row['day']])) {
                $days[$row['day']][$row['kind']] += (int) $row['count'];
                $days[$row['day']]['seconds'] += (int) $row['seconds'];
            }
        };
        $this->saved($publication, $from, $to)->whereIn('kind', ['visits', 'readers'])->get()->each($add);
        foreach ($this->open($publication, $from, $to) as $rows) {
            array_walk($rows, static fn (array $row) => $add($row));
        }

        return $days;
    }

    private function saved(Publication $publication, string $from, string $to): Builder
    {
        return $this->database->table('flipbook_daily')->where('publication_id', $publication->id)->whereBetween('day', [$from, $to]);
    }

    /** @return iterable<list<array<string, int|string>>> of each day that is not saved yet */
    private function open(Publication $publication, string $from, string $to): iterable
    {
        $days = Visit::query()->where('publication_id', $publication->id)->whereBetween('day', [$from, $to])->where('totalled', false)->distinct()->pluck('day');
        foreach ($days as $day) {
            yield $this->add($publication->id, $day);
        }
    }

    /** @return list<array<string, int|string>> rows for flipbook_daily */
    private function add(int $publication, string $day): array
    {
        $visits = fn (): Builder => $this->database->table('flipbook_visits as v')->where('v.publication_id', $publication)->where('v.day', $day);
        $pages = fn (): Builder => $visits()->join('flipbook_page_views as p', 'p.visit_id', '=', 'v.id');
        $count = fn (string $what) => $this->database->raw("count($what) as count");
        $sum = fn (string $column) => $this->database->raw("sum($column) as seconds");
        $rows = [];
        $row = static function (string $kind, int $count, int $seconds = 0, string $name = '', int $version = 0) use (&$rows, $publication, $day): void {
            $rows[] = ['publication_id' => $publication, 'day' => $day, 'kind' => $kind, 'version_id' => $version, 'name' => $name, 'count' => $count, 'seconds' => $seconds];
        };
        $all = $visits()->first([$count('*'), $sum('v.seconds')]);
        $row('visits', (int) $all->count, (int) $all->seconds);
        $row('readers', (int) $visits()->value($this->database->raw('count(distinct v.reader)')));
        foreach ($pages()->groupBy('v.version_id', 'p.page')->get(['v.version_id', 'p.page', $count('*'), $sum('p.seconds')]) as $found) {
            $row('page', (int) $found->count, (int) $found->seconds, (string) $found->page, (int) $found->version_id);
        }
        foreach ($visits()->groupBy('v.version_id', 'v.last_page')->get(['v.version_id', 'v.last_page', $count('*')]) as $found) {
            $row('last', (int) $found->count, 0, (string) $found->last_page, (int) $found->version_id);
        }
        foreach ($visits()->whereNotNull('v.referrer')->groupBy('v.referrer')->get(['v.referrer', $count('*')]) as $found) {
            $row('referrer', (int) $found->count, 0, $found->referrer);
        }
        $versions = $visits()->distinct()->pluck('v.version_id');
        foreach (Article::query()->where('publication_id', $publication)->get() as $article) {
            [$reads, $seconds] = [0, 0];
            foreach ($versions as $version) {
                // Its pages may be others in another PDF.
                [$first, $last] = $article->version_id === null || $article->version_id === (int) $version ? [$article->first_page, $article->last_page] : $article->places[$version] ?? [0, 0];
                $here = fn (): Builder => $pages()->where('v.version_id', $version)->whereBetween('p.page', [$first, $last]);
                $reads += (int) $here()->where('p.seconds', '>=', self::READ)->value($this->database->raw('count(distinct v.id)'));
                $seconds += (int) $here()->sum('p.seconds');
            }
            if ($reads > 0) {
                $row('article', $reads, $seconds, (string) $article->id);
            }
        }

        return $rows;
    }
}
