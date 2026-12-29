<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Events\ArticleShared;
use FlipbookKit\Http\Access;
use FlipbookKit\Http\Csv;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\ShortLink;
use FlipbookKit\Models\Version;
use FlipbookKit\Models\Visit;
use FlipbookKit\Statistics\Robots;
use FlipbookKit\Statistics\Totals;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\TestWith;

/** What readers report, and what it adds up to. */
final class StatisticsTest extends ProcessingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Gate::define(Access::PUBLISH, static fn (GenericUser $user, ?Publication $publication = null): bool => $user->id === 'amal');
        $this->publishAssets();
        $this->travelTo('2027-03-10T10:00:00Z');
    }

    public function test_reports_add_up_and_can_be_repeated(): void
    {
        $version = $this->ready();
        $this->report($version, 'a', [1 => 3], 1, 3)->assertOk()->assertExactJson(['stop' => false, 'over' => false]);
        $this->travel(60)->seconds();
        for ($i = 0; $i < 3; $i++) {
            $this->report($version, 'a', [1 => 5, 2 => 20, 3 => 20], 3, 25);
        }
        // An older report that comes late.
        $this->report($version, 'a', [1 => 3], 3, 3);
        $this->report($version, 'b', [1 => 4], 1, 4, ip: '10.0.0.9');
        $kinds = $this->totals($version);
        self::assertSame([['name' => '', 'version_id' => 0, 'count' => 2, 'seconds' => 29]], $kinds['visits']);
        self::assertSame(2, $kinds['readers'][0]['count']);
        self::assertSame([[1, 2, 9], [2, 1, 20], [3, 1, 20]], self::rows($kinds['page']));
        self::assertSame([[1, 1, 0], [3, 1, 0]], self::rows($kinds['last']));
    }

    public function test_nobody_reads_for_longer_than_time_has_passed_or_pages_that_do_not_exist(): void
    {
        $version = $this->ready();
        $this->report($version, 'a', [1 => 9999, 11 => 5, 0 => 5], 1, 9999);
        self::assertSame([[1, 1, 30]], self::rows($this->totals($version)['page']));
        self::assertSame(30, $this->totals($version)['visits'][0]['seconds']);
        foreach ([['visit' => 'x'], ['last' => 11], ['pages' => 'x'], ['pages' => [1 => -1]], ['actions' => [['search']]], ['visit' => str_repeat('A', 32)]] as $wrong) {
            $this->send($version, $wrong)->assertUnprocessable();
        }
        $this->send($version, ['actions' => [['made-up', 'x'], ['share', "bad \xF0\x9F\x98\x80"]]])->assertOk();
        self::assertSame(['last', 'page', 'readers', 'share', 'visits'], collect($this->totals($version))->keys()->sort()->values()->all());
    }

    public function test_a_visit_ends_after_a_while(): void
    {
        $version = $this->ready();
        $this->report($version, 'a', [1 => 3], 1, 3);
        $this->travel(Visit::LONGEST + 1)->seconds();
        $this->report($version, 'a', [1 => 9], 1, 9)->assertExactJson(['stop' => false, 'over' => true]);
        self::assertSame(3, Visit::query()->sole()->seconds);
        // Nor can it go on in another publication.
        $this->report($this->ready('Other'), 'a', [1 => 9], 1, 9)->assertJson(['over' => true]);
    }

    public function test_actions_are_counted_once_and_told_to_the_site(): void
    {
        Event::fake([ArticleShared::class]);
        $version = $this->ready();
        $article = $version->publication->articles()->create(['title' => 'Nile', 'first_page' => 2]);
        $actions = [['search', '  النِّيل  '], ['share', 'copy']];
        $this->send($version, ['actions' => $actions, 'article' => $article->id]);
        $this->send($version, ['actions' => [...$actions, ['share', 'copy'], ['print', '']], 'article' => $article->id]);
        $kinds = $this->totals($version);
        self::assertSame([1, 2, 1], [$kinds['search'][0]['count'], $kinds['share'][0]['count'], $kinds['print'][0]['count']]);
        self::assertSame(trim($kinds['search'][0]['name']), $kinds['search'][0]['name']);
        Event::assertDispatchedTimes(ArticleShared::class, 2);
        Event::assertDispatched(ArticleShared::class, static fn (ArticleShared $event): bool => $event->article?->id === $article->id && $event->publication->id === $version->publication_id);
    }

    public function test_programs_and_publishers_are_left_out(): void
    {
        $version = $this->ready();
        $short = ShortLink::to($version->publication)->url();
        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1)');
        $this->get('/read/spring')->assertOk();
        $this->get($short)->assertRedirect();
        $this->send($version, [])->assertExactJson(['stop' => true]);
        $this->withHeader('User-Agent', 'Mozilla/5.0 Firefox/140.0');
        $this->send($version, ['automated' => true])->assertExactJson(['stop' => true]);
        $this->actingAs(new GenericUser(['id' => 'amal']));
        $this->get('/read/spring')->assertSee('&quot;statistics&quot;:null', false);
        $this->get($short);
        $this->send($version, [])->assertExactJson(['stop' => true]);
        self::assertSame(['filtered' => [['name' => '', 'version_id' => 0, 'count' => 2, 'seconds' => 0]]], $this->totals($version));
        $this->app->make('auth')->forgetGuards();
        $this->get($short);
        self::assertSame('all', $this->totals($version)['short'][0]['name']);
        self::assertSame(0, Visit::query()->count());
    }

    #[TestWith(['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', false])]
    #[TestWith(['Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1', false])]
    #[TestWith(['Mozilla/5.0 (Linux; Android 13; CUBOT X70) AppleWebKit/537.36 Chrome/140.0 Mobile Safari/537.36', false])]
    #[TestWith(['Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 Chrome/140 Mobile [FBAN/FB4A;FBAV/480]', false])]
    #[TestWith(['Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)', true])]
    #[TestWith(['facebookexternalhit/1.1', true])]
    #[TestWith(['WhatsApp/2.23.20', true])]
    #[TestWith(['Mozilla/5.0 HeadlessChrome/140.0', true])]
    #[TestWith(['curl/8.0', true])]
    #[TestWith(['', true])]
    public function test_programs_are_told_by_their_name(string $agent, bool $robot): void
    {
        self::assertSame($robot, Robots::is($agent));
    }

    public function test_readers_cannot_be_found_again(): void
    {
        $version = $this->ready();
        $this->report($version, 'a', [1 => 3], 1, 3, ip: '10.1.2.3');
        $this->report($version, 'b', [1 => 3], 1, 3, ip: '10.1.2.3');
        self::assertSame(1, $this->totals($version)['readers'][0]['count']);
        $this->travel(1)->days();
        $this->report($version, 'c', [1 => 3], 1, 3, ip: '10.1.2.3');
        self::assertSame(2, Visit::query()->distinct()->count('reader'));
        self::assertStringNotContainsString('10.1.2.3', (string) json_encode(Visit::query()->get()));
        $this->travel(1)->days();
        $this->artisan('flipbook:tend')->assertSuccessful();
        self::assertSame(['secret:2027-03-11'], DB::table('flipbook_tasks')->where('name', 'like', 'secret:%')->pluck('name')->all());
    }

    public function test_only_the_name_of_the_other_site_is_kept(): void
    {
        $version = $this->ready();
        $this->send($version, ['referrer' => 'https://www.News.example/private?user=mona']);
        $this->send($version, ['visit' => str_repeat('b', 32), 'referrer' => 'http://localhost/read/other']);
        $this->send($version, ['visit' => str_repeat('c', 32), 'referrer' => 'http:///']);
        self::assertSame(['news.example', null, null], Visit::query()->orderBy('id')->pluck('referrer')->all());
    }

    public function test_saved_days_hold_the_same_as_the_visits_did(): void
    {
        $version = $this->ready();
        $version->publication->articles()->create(['title' => 'Nile', 'first_page' => 2, 'last_page' => 3]);
        foreach (['a', 'b', 'c'] as $i => $name) {
            $this->travelTo("2027-03-1$i 10:00:00");
            $this->send($version, ['visit' => str_repeat($name, 32), 'pages' => [1 => 2, 2 => 6 + $i, 3 => 1], 'last' => $i + 1, 'seconds' => 9 + $i, 'referrer' => 'https://a.example', 'actions' => [['share', 'copy']]]);
        }
        $raw = $this->totals($version);
        $days = $this->days($version);
        self::assertSame(3, $raw['article'][0]['count']);
        self::assertSame(6 + 7 + 8 + 3, $raw['article'][0]['seconds']);
        self::assertSame([1, 1, 1], array_column(array_slice($days, -3), 'visits'));

        // The last day may still change.
        $this->artisan('flipbook:tend')->expectsOutputToContain('Days added up: 2')->assertSuccessful();
        self::assertSame($raw, $this->totals($version));
        // Runs that are repeated, or were missed.
        $this->travel(5)->days();
        foreach ([1, 0] as $count) {
            $this->artisan('flipbook:tend')->expectsOutputToContain("Days added up: $count")->assertSuccessful();
            self::assertSame($raw, $this->app->make(Totals::class)->between($version->publication, '2027-03-01', '2027-03-20'));
        }
        // Nothing is lost when the visits are removed.
        config(['flipbook.statistics.keep_days' => 7]);
        $this->travel(2)->days();
        $this->artisan('flipbook:tend')->expectsOutputToContain('Old visits removed: 2')->assertSuccessful();
        self::assertSame([1, 3], [Visit::query()->count(), DB::table('flipbook_page_views')->count()]);
        self::assertSame($raw, $this->app->make(Totals::class)->between($version->publication, '2027-03-01', '2027-03-20'));
    }

    public function test_visits_are_never_removed_before_they_are_added_up(): void
    {
        $version = $this->ready();
        $this->report($version, 'a', [1 => 3], 1, 3);
        $this->travel(400)->days();
        self::assertSame(0, $this->app->make(Totals::class)->prune(90));
        $this->artisan('flipbook:tend')->expectsOutputToContain('Old visits removed: 1');
        self::assertSame(1, $this->app->make(Totals::class)->between($version->publication, '2027-03-10', '2027-03-10')['visits'][0]['count']);
    }

    public function test_days_begin_at_midnight_of_the_site(): void
    {
        config(['app.timezone' => 'Africa/Cairo']);
        $version = $this->ready();
        // 23:59:50 and 00:00:10 in Cairo.
        $this->travelTo('2027-03-14T21:59:50Z');
        $this->report($version, 'a', [1 => 3], 1, 3)->assertOk();
        $this->travelTo('2027-03-14T22:00:10Z');
        $this->report($version, 'b', [1 => 3], 1, 3);
        // A visit belongs to the day on which it began.
        $this->report($version, 'a', [1 => 20], 1, 20);
        $days = $this->days($version);
        self::assertSame(['2027-03-14' => [1, 20], '2027-03-15' => [1, 3]], array_map(static fn (array $day): array => [$day['visits'], $day['seconds']], array_slice($days, -2)));
        self::assertCount(30, $days);
        // The clock changes on 2027-04-30 in Cairo: no day is lost or doubled.
        $this->travelTo('2027-05-05T10:00:00Z');
        self::assertCount(30, $this->days($version));
        self::assertCount(30, array_unique(array_keys($this->days($version))));
    }

    public function test_articles_are_counted_where_they_were_in_each_pdf(): void
    {
        $version = $this->ready();
        $article = $version->publication->articles()->create(['title' => 'Nile', 'first_page' => 2, 'last_page' => 2]);
        $version->publication->putOnline($version);
        $this->report($version, 'a', [2 => 10, 5 => 10], 5, 20);
        $new = $this->upload(__FILE__, 'books', $version->publication, 2);
        $new->forceFill(['status' => 'ready', 'step' => null, 'page_count' => 10])->save();
        $version->publication->fresh()->putOnline($new);
        $article->fresh()->forceFill(['version_id' => $new->id, 'first_page' => 5, 'last_page' => 5])->save();
        $this->report($new, 'b', [2 => 10, 5 => 7], 5, 17);
        $row = $this->totals($version)['article'][0];
        self::assertSame([(string) $article->id, 2, 17], [$row['name'], $row['count'], $row['seconds']]);
    }

    public function test_the_page_shows_the_numbers(): void
    {
        $version = $this->ready();
        $article = $version->publication->articles()->create(['title' => 'Nile <b>', 'first_page' => 2, 'last_page' => 3]);
        $this->get(ShortLink::to($version->publication, $article, 3)->url());
        $this->send($version, ['referrer' => 'https://news.example/']);
        $this->travel(200)->seconds();
        $this->send($version, ['pages' => [1 => 5, 2 => 125], 'last' => 2, 'seconds' => 130, 'actions' => [['search', '<script>'], ['download', '']]]);
        $this->actingAs(new GenericUser(['id' => 'amal']));
        $page = $this->get("/flipbook/publications/{$version->publication_id}/statistics?days=7")->assertOk();
        $page->assertSee('<dd><bdi>2:10</bdi></dd>', false)->assertSee('Page 2: seen 1 times, 2:05 on average')->assertSee('Nile &lt;b&gt;, page 3', false)
            ->assertSee('news.example')->assertDontSee('<script>', false)->assertSee('data-height="100"', false);
        self::assertSame(7 + 10, substr_count((string) $page->getContent(), 'data-height='));
        foreach ([90, 365, 'x', 0] as $days) {
            $this->get("/flipbook/publications/{$version->publication_id}/statistics?days=$days")->assertOk()->assertSee('news.example');
        }
        $this->app->setLocale('ar');
        $this->get("/flipbook/publications/{$version->publication_id}/statistics")->assertOk()->assertDontSee('flipbook::pages');
    }

    public function test_a_spreadsheet_never_runs_what_readers_wrote(): void
    {
        $version = $this->ready();
        $this->send($version, ['actions' => [['search', '=HYPERLINK("https://evil.example")'], ['search', 'كلمة, "two"']], 'pages' => [1 => 3]]);
        $answer = $this->actingAs(new GenericUser(['id' => 'amal']))->get("/flipbook/publications/{$version->publication_id}/statistics.csv?days=7")->assertOk();
        self::assertStringContainsString('spring-statistics.csv', (string) $answer->headers->get('Content-Disposition'));
        $text = $answer->streamedContent();
        self::assertStringStartsWith("\u{FEFF}kind,name,pdf,count,seconds\r\n", $text);
        self::assertStringContainsString("page,1,1,1,3\r\n", $text);
        self::assertStringNotContainsString(',=', $text);
        self::assertStringNotContainsString(',"=', $text);
        foreach (['=1', '+1', '-1', '@x', "\t=1", ' =1', "\u{FEFF}=1"] as $cell) {
            self::assertStringStartsWith("'", (string) Csv::cell($cell));
        }
        self::assertSame([5, 'a=1', null], [Csv::cell(5), Csv::cell('a=1'), Csv::cell(null)]);
    }

    public function test_people_are_named_only_when_the_site_wants_it(): void
    {
        $version = $this->ready();
        $this->actingAs(new GenericUser(['id' => 'mona', 'name' => 'Mona', 'email' => 'mona@example.com']));
        $this->report($version, 'a', [1 => 3], 1, 3);
        self::assertNull(Visit::query()->sole()->person);
        config(['flipbook.statistics.name_signed_in' => true]);
        $this->report($version, 'a', [1 => 4], 1, 4);
        $this->report($version, 'b', [1 => 4, 2 => 1], 1, 4);
        $visit = Visit::query()->first();
        self::assertSame('Mona', $visit->person_name);
        $before = $this->totals($version);

        $this->app->make('auth')->forgetGuards();
        $this->actingAs(new GenericUser(['id' => 'amal']));
        $address = "/flipbook/publications/{$version->publication_id}/statistics";
        $this->get($address)->assertSee('Named readers')->assertSee('Mona');
        $this->post("$address/forget", ['person' => $visit->person])->assertStatus(303);
        $this->post("$address/forget")->assertStatus(303);
        $this->get($address)->assertDontSee('Named readers')->assertDontSee('Mona');
        self::assertSame($before, $this->totals($version));
    }

    public function test_statistics_can_be_switched_off(): void
    {
        config(['flipbook.statistics.enabled' => false]);
        $version = $this->ready();
        $this->get('/read/spring')->assertSee('&quot;statistics&quot;:null', false);
        $this->send($version, [])->assertExactJson(['stop' => true]);
        $this->withHeader('User-Agent', 'curl/8')->get('/read/spring');
        self::assertSame([], $this->totals($version));
        $this->actingAs(new GenericUser(['id' => 'amal']))->get("/flipbook/publications/{$version->publication_id}/statistics")->assertSee('switched off');
    }

    public function test_nobody_can_fill_the_table_with_names(): void
    {
        $version = $this->ready();
        for ($i = 0; $i < 3; $i++) {
            $this->send($version, ['visit' => str_repeat((string) $i, 32), 'actions' => array_map(static fn (int $n): array => ['search', "word $i $n"], range(1, 200))]);
        }
        $names = DB::table('flipbook_daily')->where('kind', 'search');
        self::assertSame([501, 600], [$names->count(), (int) $names->sum('count')]);
    }

    public function test_everything_goes_with_the_publication(): void
    {
        $version = $this->ready();
        $this->send($version, ['actions' => [['print', '']]]);
        $version->publication->fresh()->delete();
        foreach (['flipbook_visits', 'flipbook_page_views', 'flipbook_daily'] as $table) {
            self::assertSame(0, DB::table($table)->count(), $table);
        }
    }

    /** @param array<string, mixed> $more */
    private function send(Version $version, array $more, string $ip = '127.0.0.1'): \Illuminate\Testing\TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson("/flipbook/versions/{$version->id}/visits",
            $more + ['visit' => str_repeat('a', 32), 'article' => null, 'referrer' => '', 'pages' => [1 => 1], 'last' => 1, 'seconds' => 1, 'actions' => [], 'automated' => false]);
    }

    /** @param array<int, int> $pages */
    private function report(Version $version, string $visit, array $pages, int $last, int $seconds, string $ip = '127.0.0.1'): \Illuminate\Testing\TestResponse
    {
        return $this->send($version, ['visit' => str_repeat($visit, 32), 'pages' => $pages, 'last' => $last, 'seconds' => $seconds], $ip);
    }

    /** @return array<string, list<array{name: string, version_id: int, count: int, seconds: int}>> of the last 30 days */
    private function totals(Version $version): array
    {
        return $this->app->make(Totals::class)->between($version->publication, now()->subDays(29)->format('Y-m-d'), now()->addDay()->format('Y-m-d'));
    }

    /** @return array<string, array{visits: int, readers: int, seconds: int}> */
    private function days(Version $version): array
    {
        return $this->app->make(Totals::class)->days($version->publication, \FlipbookKit\Statistics\Day::ago(29), \FlipbookKit\Statistics\Day::today());
    }

    /**
     * @param  list<array{name: string, version_id: int, count: int, seconds: int}>  $rows
     * @return list<array{int, int, int}> in the order of the pages
     */
    private static function rows(array $rows): array
    {
        $rows = array_map(static fn (array $row): array => [(int) $row['name'], $row['count'], $row['seconds']], $rows);
        sort($rows);

        return $rows;
    }

    /** As if it had been processed. */
    private function ready(string $title = 'Spring'): Version
    {
        $publication = Publication::create(['title' => $title, 'state' => 'published']);
        $version = $this->upload(__FILE__, 'books', $publication);
        $version->forceFill(['status' => 'ready', 'step' => null, 'page_count' => 10])->save();
        $publication->currentVersion()->associate($version)->save();

        return $version;
    }
}
