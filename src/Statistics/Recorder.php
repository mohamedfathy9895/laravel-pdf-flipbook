<?php

declare(strict_types=1);

namespace FlipbookKit\Statistics;

use FlipbookKit\Events\ArticleShared;
use FlipbookKit\Extraction\PlainText;
use FlipbookKit\Models\Article;
use FlipbookKit\Models\Version;
use FlipbookKit\Models\Visit;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Request;

/**
 * Saves what the browser of a reader reports. Each report holds everything since
 * the visit began, so one that is repeated or arrives late changes nothing.
 */
final class Recorder
{
    /** What readers do, besides turning pages. */
    private const ACTIONS = ['search', 'share', 'download', 'print', 'quote'];

    public function __construct(private readonly ConnectionInterface $database, private readonly Counter $counter) {}

    /**
     * @param  array{visit: string, article: int|null, referrer: string|null, pages: array<int, int>, last: int, seconds: int, actions: list<array{string, string}>}  $report
     * @return bool false when this visit is over, and the browser should begin another
     */
    public function record(Request $request, Version $version, array $report, ?Person $person): bool
    {
        $now = now()->getTimestamp();
        $article = $report['article'] === null ? null : $version->publication->articles()->find($report['article']);
        // Named by the browser, so that a first report which is sent twice is one visit.
        $visit = Visit::query()->where('token', $report['visit'])->first()
            ?? Visit::query()->createOrFirst(['token' => $report['visit']], [
                'publication_id' => $version->publication_id, 'version_id' => $version->id, 'article_id' => $article?->id,
                'day' => Day::of($now), 'started_at' => $now, 'reader' => $this->reader($request), 'referrer' => self::site($report['referrer'], $request),
                'seconds' => 0, 'last_page' => $report['last'], 'actions' => 0,
            ]);
        if ($visit->version_id !== $version->id || $now - $visit->started_at > Visit::LONGEST) {
            return false;
        }
        $fresh = $this->database->transaction(function () use ($visit, $version, $report, $person, $now): array {
            // Reports of one visit wait for each other here. It writes before it reads, because SQLite
            // lets others finish only then, and otherwise fails with "database is locked".
            Visit::query()->whereKey($visit->id)->update(['last_page' => $report['last']]);
            $visit = Visit::query()->whereKey($visit->id)->firstOrFail();
            // Nobody reads for longer than time has passed. The first report comes a little after the beginning.
            $most = $now - $visit->started_at + 30;
            $known = $visit->pages()->pluck('seconds', 'page')->all();
            foreach (array_slice($report['pages'], 0, 2000, true) as $page => $seconds) {
                $seconds = min($seconds, $most);
                if ($page < 1 || $page > ($version->page_count ?? 0) || $seconds < 0 || $seconds <= ($known[$page] ?? -1)) {
                    continue;
                }
                isset($known[$page]) ? $visit->pages()->where('page', $page)->update(['seconds' => $seconds])
                    : $visit->pages()->create(['page' => $page, 'seconds' => $seconds]);
            }
            $actions = array_slice($report['actions'], $visit->actions, 200 - $visit->actions);
            $visit->fill(['seconds' => max($visit->seconds, min($report['seconds'], $most)), 'last_page' => $report['last'], 'actions' => $visit->actions + count($actions)]
                + ($person === null ? [] : ['person' => $person->key, 'person_name' => $person->name, 'lead_id' => $person->lead]))->save();

            return $actions;
        });
        foreach ($fresh as [$kind, $name]) {
            if (in_array($kind, self::ACTIONS, true)) {
                $this->counter->add($version->publication_id, $kind, $kind === 'search' ? PlainText::of($name) : mb_scrub($name));
                if ($kind === 'share') {
                    event(new ArticleShared($version->publication, $article, $name));
                }
            }
        }

        return true;
    }

    /**
     * The same for one person on one day, and another one on the next. It is made
     * with a secret that is thrown away soon after, so not even the site can find
     * the address behind it.
     */
    private function reader(Request $request): string
    {
        return substr(hash_hmac('sha256', $request->ip().'|'.$request->userAgent(), $this->secret(Day::today())), 0, 32);
    }

    private function secret(string $day): string
    {
        $tasks = fn () => $this->database->table('flipbook_tasks')->where('name', "secret:$day");
        $this->database->table('flipbook_tasks')->insertOrIgnore(['name' => "secret:$day", 'claim' => bin2hex(random_bytes(16))]);

        return (string) $tasks()->value('claim');
    }

    /** The site that led here. Only its name, as the rest of the address may say something about the reader. */
    private static function site(?string $referrer, Request $request): ?string
    {
        $host = $referrer === null ? null : parse_url($referrer, PHP_URL_HOST);
        if (! is_string($host) || $host === '' || strcasecmp($host, $request->getHost()) === 0) {
            return null;
        }

        return mb_substr(mb_scrub(strtolower((string) preg_replace('~^www\.~i', '', $host))), 0, 100);
    }
}
