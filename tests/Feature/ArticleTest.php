<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Http\Access;
use FlipbookKit\Models\Article;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Version;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;

/** Articles: how publishers change them, their addresses, previews and lists. */
final class ArticleTest extends ProcessingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Gate::define(Access::PUBLISH, static fn (GenericUser $user, ?Publication $publication = null): bool => $user->id === 'amal');
        $this->publishAssets();
    }

    public function test_an_article_is_made_changed_and_deleted(): void
    {
        $id = $this->ready('Spring')->publication_id;
        $made = $this->amal()->postJson("/flipbook/publications/$id/articles", ['title' => 'النيل في الشتاء', 'first_page' => 4, 'section' => 'سفر'])
            ->assertCreated()->assertJson(['slug' => 'النيل-في-الشتاء', 'first_page' => 4, 'last_page' => 4, 'section' => 'سفر', 'author' => null, 'image' => null])->json();
        self::assertSame('http://localhost/read/spring/'.rawurlencode('النيل-في-الشتاء'), $made['url']);
        $change = fn (array $input) => $this->amal()->patchJson("/flipbook/articles/{$made['id']}", $input);
        $change(['last_page' => 6, 'author' => 'Mona'])->assertOk()->assertJson(['first_page' => 4, 'last_page' => 6, 'author' => 'Mona', 'section' => 'سفر']);
        $change(['first_page' => 5])->assertJson(['first_page' => 5, 'last_page' => 6]);
        $change(['first_page' => 8])->assertJson(['first_page' => 8, 'last_page' => 8]);
        $change(['last_page' => null, 'author' => null])->assertJson(['last_page' => 8, 'author' => null]);
        $this->getJson("/flipbook/publications/$id/articles.json")->assertJsonCount(1, 'articles');

        $this->postJson("/flipbook/publications/$id/articles", ['title' => 'النيل في الشتاء', 'first_page' => 1])->assertJson(['slug' => 'النيل-في-الشتاء-2']);
        $other = $this->ready('Other');
        $this->postJson("/flipbook/publications/{$other->publication_id}/articles", ['title' => 'النيل في الشتاء', 'first_page' => 1])->assertJson(['slug' => 'النيل-في-الشتاء']);
        $this->deleteJson("/flipbook/articles/{$made['id']}")->assertOk();
        $this->deleteJson("/flipbook/articles/{$made['id']}")->assertNotFound();
        self::assertSame(2, Article::query()->count());
    }

    /** @param array<string, mixed> $input */
    #[TestWith([['first_page' => 1], 'title'])]
    #[TestWith([['title' => 'x'], 'first_page'])]
    #[TestWith([['title' => 'x', 'first_page' => 0], 'first_page'])]
    #[TestWith([['title' => 'x', 'first_page' => 11], 'first_page'])]
    #[TestWith([['title' => 'x', 'first_page' => 5, 'last_page' => 4], 'last_page'])]
    #[TestWith([['title' => 'x', 'first_page' => 5, 'last_page' => 11], 'last_page'])]
    #[TestWith([['title' => ['x'], 'first_page' => 5], 'title'])]
    public function test_what_makes_no_sense_is_refused(array $input, string $field): void
    {
        $id = $this->ready('Spring')->publication_id;
        $this->amal()->postJson("/flipbook/publications/$id/articles", $input)->assertUnprocessable()->assertJsonValidationErrorFor($field);
        self::assertSame(0, Article::query()->count());
    }

    public function test_the_address_opens_the_article_and_shows_a_preview_without_scripts(): void
    {
        config(['app.name' => 'The Site']);
        $version = $this->ready('Spring');
        $article = $this->article($version, ['title' => 'The "Nile" <1>', 'excerpt' => 'Along the river & back.', 'author' => 'Mona', 'first_page' => 4, 'last_page' => 6]);
        $page = $this->get("/read/spring/{$article->slug}")->assertOk()
            ->assertSee('<title>The &quot;Nile&quot; &lt;1&gt; - Spring</title>', false)
            ->assertSee('<meta property="og:title" content="The &quot;Nile&quot; &lt;1&gt;">', false)
            ->assertSee('<meta name="description" content="Along the river &amp; back.">', false)
            ->assertSee('<meta property="og:description" content="Along the river &amp; back.">', false)
            ->assertSee('<meta property="og:type" content="article">', false)
            ->assertSee('<meta property="og:url" content="'.$article->url().'">', false)
            ->assertSee('<meta property="og:site_name" content="The Site">', false)
            ->assertSee('<meta name="author" content="Mona">', false)
            // Without a picture of its own, it has that of the publication.
            ->assertSee("<meta property=\"og:image\" content=\"http://localhost/flipbook/versions/{$version->id}/files/share.jpg\">", false)
            ->assertSee('content="summary_large_image"', false);
        self::assertSame(4, $this->given($page->getContent())['page']);
        $this->get('/read/spring')->assertSee('<title>Spring</title>', false)->assertSee('content="website"', false)->assertDontSee('og:description', false);
        $this->get('/read/spring/nothing')->assertNotFound();
        $this->get("/read/other/{$article->slug}")->assertNotFound();
    }

    public function test_a_picture_is_kept_shown_replaced_and_removed(): void
    {
        $version = $this->ready('Spring');
        $article = $this->article($version);
        $send = fn (?UploadedFile $file) => $this->amal()->post("/flipbook/articles/{$article->id}/image", $file === null ? [] : ['image' => $file], ['Accept' => 'application/json']);
        $first = $send(UploadedFile::fake()->image('a.jpg', 900, 1200))->assertOk()->json('image');
        self::assertStringStartsWith("http://localhost/flipbook/articles/{$article->id}/image.jpg?v=", $first);
        $this->app->make('auth')->forgetGuards();
        $this->get($first)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $size = getimagesizefromstring((string) $this->get("/flipbook/articles/{$article->id}/share.jpg")->assertOk()->streamedContent());
        self::assertSame([1200, 630], [$size[0], $size[1]]);
        $this->get($article->url())->assertSee("/flipbook/articles/{$article->id}/share.jpg?v=", false)->assertSee('og:image:width', false);

        $second = $send(UploadedFile::fake()->image('b.jpg', 100, 100))->json('image');
        self::assertNotSame($first, $second);
        $folder = "flipbook/{$version->publication_id}/articles";
        self::assertCount(2, Storage::disk('books')->files($folder));
        $send(UploadedFile::fake()->create('c.jpg', 10))->assertUnprocessable();
        $send(UploadedFile::fake()->image('d.png', 10, 10))->assertUnprocessable();
        self::assertSame($second, $article->fresh()->pictureUrl());
        $send(null)->assertOk()->assertJson(['image' => null]);
        self::assertSame([], Storage::disk('books')->files($folder));
        $this->get($first)->assertNotFound();

        $send(UploadedFile::fake()->image('e.jpg', 100, 100));
        $this->deleteJson("/flipbook/publications/{$version->publication_id}")->assertOk();
        self::assertSame([], Storage::disk('books')->allFiles('flipbook'));
        self::assertSame([0, 0, 0], [Publication::query()->count(), Version::query()->count(), Article::query()->count()]);
    }

    public function test_the_articles_are_the_table_of_contents(): void
    {
        $version = $this->ready('Spring');
        self::assertArrayNotHasKey('contents', $this->given($this->get('/read/spring')->getContent()));
        foreach ([[5, 'Late', 'News'], [1, 'Letter', null], [3, 'Early', 'News'], [8, 'Match', 'Sport'], [9, 'More', 'News']] as [$page, $title, $section]) {
            $this->article($version, ['title' => $title, 'section' => $section, 'first_page' => $page]);
        }
        self::assertSame([
            ['title' => 'Letter', 'page' => 1],
            ['title' => 'News', 'page' => 3, 'items' => [['title' => 'Early', 'page' => 3], ['title' => 'Late', 'page' => 5]]],
            ['title' => 'Sport', 'page' => 8, 'items' => [['title' => 'Match', 'page' => 8]]],
            ['title' => 'News', 'page' => 9, 'items' => [['title' => 'More', 'page' => 9]]],
        ], $this->given($this->get('/read/spring')->getContent())['contents']);
    }

    public function test_the_list_for_other_pages_shows_only_what_can_be_opened(): void
    {
        $spring = $this->ready('Spring');
        $this->article($spring, ['title' => 'Nile <1>', 'section' => 'Travel', 'excerpt' => 'Slowly.', 'first_page' => 4]);
        $this->article($spring, ['title' => 'Chess', 'section' => 'Games', 'first_page' => 2]);
        $summer = $this->ready('Summer');
        $this->article($summer, ['title' => 'Beach', 'section' => 'Travel']);
        $summer->publication->publish(now()->subYear())->save();

        $html = Blade::render('<x-flipbook-highlights publication="spring" heading="In this issue" class="mine" />');
        self::assertStringContainsString('class="flipbook-highlights mine"', $html);
        self::assertStringContainsString('http://localhost/read/spring/nile-1', $html);
        self::assertMatchesRegularExpression('/In this issue.*Chess.*Nile &lt;1&gt;.*Slowly\./s', $html);
        self::assertStringNotContainsString('Beach', $html);
        self::assertMatchesRegularExpression('/Chess.*Nile.*Beach/s', Blade::render('<x-flipbook-highlights />'));
        self::assertMatchesRegularExpression('/^(?!.*Chess).*Nile.*Beach/s', Blade::render('<x-flipbook-highlights section="Travel" />'));
        self::assertStringNotContainsString('Nile', Blade::render('<x-flipbook-highlights :limit="1" />'));

        foreach ([['state' => 'draft'], ['state' => 'private'], ['state' => 'published', 'published_at' => now()->addDay()->getTimestamp()],
            ['state' => 'published', 'password_hash' => 'x', 'published_at' => 1], ['password_hash' => null, 'current_version_id' => null]] as $change) {
            $spring->publication->forceFill($change)->save();
            self::assertSame('', trim(Blade::render('<x-flipbook-highlights :publication="$one" />', ['one' => $spring->publication->fresh()])), json_encode($change));
            self::assertStringNotContainsString('Nile', Blade::render('<x-flipbook-highlights />'), json_encode($change));
        }
        self::assertSame('', trim(Blade::render('<x-flipbook-highlights publication="gone" />')));
    }

    public function test_the_page_with_the_articles(): void
    {
        $version = $this->ready('Spring');
        $this->article($version, ['title' => 'Nile']);
        $this->get("/flipbook/publications/{$version->publication_id}/articles", ['Accept' => 'application/json'])->assertUnauthorized();
        $page = $this->amal()->get("/flipbook/publications/{$version->publication_id}/articles")->assertOk()->assertDontSee('flipbook::');
        $options = $this->given($page->getContent());
        self::assertSame([$version->id, 10, 'Nile'], [$options['version'], $options['pages'], $options['articles'][0]['title']]);
        self::assertDoesNotMatchRegularExpression('~<script(?![^>]*\ssrc=| type="application/ld)|<style|\sstyle=|\son\w+=~', (string) $page->getContent());
    }

    private function amal(): self
    {
        return $this->actingAs(new GenericUser(['id' => 'amal']));
    }

    /** @param array<string, mixed> $more */
    private function article(Version $version, array $more = []): Article
    {
        return $version->publication->articles()->create($more + ['title' => 'Nile', 'first_page' => 2])->refresh();
    }

    /** As if it had been processed. */
    private function ready(string $title): Version
    {
        $publication = Publication::create(['title' => $title, 'state' => 'published']);
        $version = $this->upload(__FILE__, 'books', $publication);
        $version->forceFill(['status' => 'ready', 'step' => null, 'page_count' => 10, 'cover_path' => 'cover.jpg', 'share_path' => 'share.jpg'])->save();
        $publication->currentVersion()->associate($version)->save();

        return $version;
    }

    /** @return array<string, mixed> */
    private function given(string|false $page): array
    {
        self::assertSame(1, preg_match('~data-flipbook="([^"]*)"~', (string) $page, $m));

        return json_decode(html_entity_decode($m[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);
    }
}
