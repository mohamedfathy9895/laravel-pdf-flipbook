<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Extraction\PageText;
use FlipbookKit\Extraction\TextQuality;
use FlipbookKit\Extraction\Word;
use FlipbookKit\Http\Access;
use FlipbookKit\Models\Page;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Quote;
use FlipbookKit\Models\Version;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;

/** Search, quotes and reading as text: the same on every database. */
final class SearchTest extends ProcessingTestCase
{
    private const PAGES = [
        "The Nile Café opens in New York.\nNew guests from York are welcome; the well-known cat sleeps.",
        "كَتَبَ الطالبُ على اللوحِ والمُعلِّمُ يقرأ.\nذهبنا إلى المكتبة العامة عام ٢٠٢٧ وللكتاب فيها مكان",
        "Education is 100% free_of charge. Catalogue 5 of 50.\nمسؤول القاهرة وبالقاهرة يعيش الناس",
        "東京都の新しい図書館\nNew ideas, York",
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Gate::define(Access::PUBLISH, static fn (GenericUser $user, ?Publication $publication = null): bool => $user->id === 'amal');
        $this->publishAssets();
    }

    /** @return iterable<string, array{string, list<int>}> */
    public static function queries(): iterable
    {
        yield 'capitals and accents' => ['CAFE', [1]];
        yield 'words that stand together come first' => ['new york', [1, 4]];
        yield 'together over the end of a line' => ['york new guests', [1]];
        yield 'the beginning of a word' => ['cat', [1, 3]];
        yield 'not the middle of one' => ['ucation', []];
        yield 'part of a joined word' => ['known', [1]];
        yield 'signs count for nothing' => ['well—known!', [1]];
        yield 'one digit is a whole word' => ['5', [3]];
        yield 'wildcards are not special' => ['%', []];
        yield 'nor underlines' => ['e_o', []];
        yield 'nor patterns' => ['.*', []];
        yield 'all words must be there' => ['sleeps education', []];
        yield 'on one page, apart' => ['charge education', [3]];
        yield 'vowel marks' => ['كتب الطالب', [2]];
        yield 'with vowel marks' => ['كَتَبَ', [2]];
        yield 'letters written in other ways' => ['الي المكتبه', [2]];
        yield 'hamza' => ['مسئول', []];
        yield 'joined before it' => ['المعلم', [2]];
        yield 'the article after a joined letter' => ['الكتاب', [2]];
        yield 'without the article' => ['قاهرة', [3]];
        yield 'with the article' => ['القاهرة', [3]];
        yield 'arabic digits' => ['2027', [2]];
        yield 'latin digits looked for with arabic ones' => ['٥٠', [3]];
        yield 'languages without spaces' => ['図書館', [4]];
        yield 'nothing' => ['', []];
        yield 'only signs' => ['؟ ...', []];
    }

    /** @param list<int> $pages */
    #[DataProvider('queries')]
    public function test_queries_find_their_pages(string $query, array $pages): void
    {
        $version = $this->ready();
        $answer = $this->search($version, $query);
        self::assertSame($pages, array_column($answer['results'], 'page'));
        self::assertSame(count($pages), $answer['total']);
        foreach ($answer['results'] as $result) {
            self::assertNotSame([], array_filter($result['snippet'], static fn (array $piece): bool => $piece[1]));
            self::assertNotSame([], $result['marks']);
            foreach ($result['marks'] as [$left, $top, $width, $height]) {
                self::assertTrue($left >= 0 && $top >= 0 && $width > 0 && $height > 0 && $left + $width <= 1 && $top + $height <= 1);
            }
        }
    }

    public function test_an_answer_shows_the_words_and_where_they_are(): void
    {
        $result = $this->search($this->ready(), 'new york')['results'];
        self::assertSame([['The Nile Café opens in', false], [' New York.', true], [' New guests from York are welcome; the well-known cat sleeps.', false]], $result[0]['snippet']);
        // The sixth and seventh word of ten points each, on a page of 200 by 100.
        self::assertEquals([[0.25, 0.1, 0.1, 0.1]], $result[0]['marks']);
        self::assertCount(2, $result[1]['marks']);
    }

    public function test_pages_that_cannot_be_trusted_and_other_publications_say_nothing(): void
    {
        $version = $this->ready(['Secret one', 'secret two']);
        $this->ready(['secret elsewhere'], 'Other');
        Page::store($version, $this->page(2, 'secret two', TextQuality::Unreadable));
        self::assertSame([1], array_column($this->search($version, 'secret')['results'], 'page'));
        $about = "/flipbook/versions/{$version->id}/pages";
        $this->getJson("$about/2/text")->assertExactJson(['text' => '']);
        $this->getJson("$about/2/words")->assertExactJson(['lines' => []]);
        $this->getJson("$about/2/reading")->assertJsonPath('pages.0.parts', null);
        $this->quote($version, 2, 0, 0)->assertUnprocessable();
        $this->getJson("$about/3/words")->assertNotFound();
        $this->getJson("/flipbook/versions/{$version->id}/search?q[]=x")->assertOk()->assertJson(['total' => 0]);
        $this->getJson("/flipbook/versions/{$version->id}/search")->assertOk()->assertJson(['total' => 0]);
        $this->get("/flipbook/versions/{$version->id}/search?q=%FF%00".str_repeat('x', 3000))->assertOk();
        $this->actingAs(new GenericUser(['id' => 'amal']))->get("/flipbook/publications/{$version->publication_id}/pdf")->assertOk()->assertSee('Pages without text that can be read: 1.');
        Page::store($version, $this->page(1, '', TextQuality::None));
        $this->get("/flipbook/publications/{$version->publication_id}/pdf")->assertSee('Search, quotes and reading as text are off.');
        self::assertFalse($this->given('/read/test')['search']);
        self::assertFalse($this->given('/read/test')['quotes']);
    }

    public function test_long_books_give_the_first_hundred_pages(): void
    {
        $answer = $this->search($this->ready(array_fill(0, 105, 'word')), 'word');
        self::assertSame([105, 100, 1, 100], [$answer['total'], count($answer['results']), $answer['results'][0]['page'], $answer['results'][99]['page']]);
    }

    public function test_a_quote_is_made_of_the_words_of_the_server(): void
    {
        $version = $this->ready();
        $answer = $this->quote($version, 1, 5, 7, ['text' => 'Something never written', 'url' => 'https://evil.example'])->assertOk();
        self::assertSame('New York. New', $answer->json('text'));
        self::assertSame($answer->json(), $this->quote($version, 1, 5, 7)->json());
        self::assertSame(1, Quote::query()->count());
        self::assertMatchesRegularExpression('~^http://localhost/read/test\?quote=[2-9a-z]{7}$~', $answer->json('url'));
        $this->get($answer->json('short'))->assertRedirect($answer->json('url'));

        $this->get($answer->json('url'))->assertOk()->assertSee('<meta property="og:description" content="“New York. New”">', false)
            ->assertSee('<link rel="canonical" href="http://localhost/read/test">', false);
        $options = $this->given($answer->json('url'));
        self::assertSame([1, null], [$options['page'], $options['notice']]);
        self::assertEquals([[1, 0.25, 0.1, 0.1, 0.1], [1, 0, 0.3, 0.05, 0.1]], $options['marks']);
        self::assertSame([[], null], [$this->given('/read/test')['marks'], $this->given('/read/test')['notice']]);
    }

    public function test_words_that_do_not_exist_cannot_be_quoted(): void
    {
        $version = $this->ready([...self::PAGES, '... !', str_repeat('word ', 150)]);
        foreach ([[1, 7, 5], [1, 0, 17], [1, 900, 901], [9, 0, 1], [5, 0, 1], [6, 0, 100], [1, -1, 2], [0, 0, 1]] as [$page, $first, $last]) {
            $this->quote($version, $page, $first, $last)->assertUnprocessable();
        }
        $this->quote($version, 6, 0, 99)->assertOk();
        $this->quote($version, 1, 0, 0, ['version' => $version->id + 1])->assertStatus(410);
        $this->postJson("/flipbook/publications/{$version->publication_id}/quotes", ['page' => 1, 'text' => 'The Nile'])->assertUnprocessable();
        $other = $this->ready(['Elsewhere'], 'Other');
        $code = basename((string) $this->quote($other, 1, 0, 0)->json('short'));
        $elsewhere = Quote::query()->where('version_id', $other->id)->value('code');
        self::assertNotSame($code, $elsewhere);
        foreach (['none', $elsewhere, "' or 1=1"] as $wrong) {
            $options = $this->given('/read/test?quote='.urlencode($wrong));
            self::assertSame([1, [], 'The quoted words are no longer in this document.'], [$options['page'], $options['marks'], $options['notice']]);
        }
        $this->get("/read/test?quote=$elsewhere")->assertDontSee('Elsewhere');
        $this->get('/read/test?quote[]=x')->assertOk();
    }

    public function test_quotes_follow_their_words_into_another_pdf(): void
    {
        $version = $this->ready();
        $publication = $version->publication;
        $article = $publication->articles()->create(['title' => 'Nile', 'first_page' => 2, 'last_page' => 3, 'version_id' => $version->id]);
        $moved = $this->quote($version, 2, 0, 3)->json('url');
        $gone = $this->quote($version, 3, 0, 2)->json('url');
        self::assertStringContainsString('/read/test/nile?quote=', $moved);

        $new = $this->version($publication, 2, ['new cover', 'another', 'And so كتب الطالب على اللوح today, كتب الطالب على', 'الطالب على اللوحة', 'Education was 100% free']);
        $publication->putOnline($new);
        $article->refresh()->forceFill(['first_page' => 3, 'last_page' => 5, 'version_id' => $new->id])->save();
        $options = $this->given($moved);
        self::assertSame([3, null], [$options['page'], $options['notice']]);
        // The third to sixth word.
        self::assertEquals([[3, 0.1, 0.1, 0.2, 0.1]], $options['marks']);
        self::assertSame($options, $this->given($moved));
        // Changed words are not the quote. Its article opens instead.
        $options = $this->given($gone);
        self::assertSame([3, [], 'The quoted words are no longer in this document.'], [$options['page'], $options['marks'], $options['notice']]);
        $this->get($gone)->assertDontSee('Education is');

        $publication->refresh()->putOnline($version);
        self::assertSame(2, $this->given($moved)['page']);
        $publication->refresh()->putOnline($new);
        $version->delete();
        self::assertSame(3, $this->given($moved)['page']);
        $article->refresh()->delete();
        $code = parse_url($moved, PHP_URL_QUERY);
        self::assertSame(3, $this->given("/read/test?$code")['page']);
    }

    public function test_a_quote_waits_for_text_that_a_browser_still_sends(): void
    {
        $version = $this->ready(['the same words']);
        $url = $this->quote($version, 1, 0, 2)->json('url');
        $new = $this->version($version->publication, 2, ['cover']);
        $new->forceFill(['text_source' => 'browser'])->save();
        $version->publication->putOnline($new);
        self::assertNotNull($this->given($url)['notice']);
        Page::store($new, $this->page(2, 'the same words'));
        self::assertSame([2, null], [$this->given($url)['page'], $this->given($url)['notice']]);
    }

    public function test_an_article_is_read_as_text(): void
    {
        $version = $this->ready(['Cover', "One line.\nAnother that goes on\nand on", 'Last page', 'After it']);
        $version->publication->articles()->create(['title' => 'Nile', 'author' => 'Amal', 'first_page' => 2, 'last_page' => 3, 'version_id' => $version->id]);
        $about = "/flipbook/versions/{$version->id}/pages";
        $this->getJson("$about/3/reading")->assertOk()->assertExactJson(['title' => 'Nile', 'author' => 'Amal', 'pages' => [
            ['page' => 2, 'parts' => [['text', 'One line.'], ['text', 'Another that goes on and on']]],
            ['page' => 3, 'parts' => [['text', 'Last page']]],
        ]]);
        $this->getJson("$about/4/reading")->assertJsonPath('title', null)->assertJsonPath('pages.0.page', 4)->assertJsonCount(1, 'pages');
    }

    /** @return array{total: int, results: list<array<string, mixed>>} */
    private function search(Version $version, string $query): array
    {
        return $this->getJson("/flipbook/versions/{$version->id}/search?q=".urlencode($query))->assertOk()->json();
    }

    /** @param array<string, mixed> $more */
    private function quote(Version $version, int $page, int $first, int $last, array $more = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson("/flipbook/publications/{$version->publication_id}/quotes", $more + ['version' => $version->id, 'page' => $page, 'first' => $first, 'last' => $last]);
    }

    /** @return array<string, mixed> what the viewer gets */
    private function given(string $address): array
    {
        preg_match('~data-flipbook="([^"]+)"~', (string) $this->get($address)->assertOk()->getContent(), $match);

        return json_decode(html_entity_decode($match[1]), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @param list<string> $pages */
    private function ready(array $pages = self::PAGES, string $title = 'Test'): Version
    {
        $publication = (new Publication(['title' => $title]))->publish();
        $publication->save();
        $version = $this->version($publication, 1, $pages);
        $publication->putOnline($version);

        return $version->setRelation('publication', $publication);
    }

    /** @param list<string> $pages */
    private function version(Publication $publication, int $number, array $pages): Version
    {
        $version = $this->upload(__FILE__, 'books', $publication, $number);
        $version->forceFill(['status' => 'ready', 'step' => null, 'page_count' => count($pages), 'text_source' => 'server'])->save();
        foreach ($pages as $i => $text) {
            Page::store($version, $this->page($i + 1, $text));
        }

        return $version;
    }

    /** Each word is 10 points wide and high, and each line 20 points below the one before. */
    private function page(int $number, string $text, TextQuality $quality = TextQuality::Good): PageText
    {
        $lines = [];
        foreach ($text === '' ? [] : explode("\n", trim($text)) as $y => $line) {
            foreach (explode(' ', $line) as $x => $word) {
                $lines[$y][] = new Word($word, $x % 20 * 10, 10 + $y * 20 + intdiv($x, 20) * 10, $x % 20 * 10 + 10, 20 + $y * 20 + intdiv($x, 20) * 10);
            }
        }

        return new PageText($number, 200, 100, $lines, $quality);
    }
}
