<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Http\Access;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\ShortLink;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;

/** Publications inside other sites. */
final class EmbedTest extends ProcessingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Gate::define(Access::PUBLISH, static fn (GenericUser $user): bool => true);
        $this->publishAssets();
    }

    #[TestWith(['*', 'frame-ancestors *'])]
    #[TestWith(['', "frame-ancestors 'self'"])]
    #[TestWith([null, "frame-ancestors 'self'"])]
    #[TestWith(['example.com, *.example.org', "frame-ancestors 'self' example.com *.example.org"])]
    #[TestWith([['https://example.com:8080'], "frame-ancestors 'self' https://example.com:8080"])]
    public function test_only_the_sites_that_are_named_may_show_it(string|array|null $domains, string $policy): void
    {
        config(['flipbook.embedding.domains' => $domains]);
        $publication = $this->publication();
        foreach (['', '?embed=1'] as $query) {
            $this->get($publication->url().$query)->assertOk()->assertHeader('Content-Security-Policy', $policy);
        }
        $publication->protectWith('a long password')->save();
        $this->get($publication->url())->assertHeader('Content-Security-Policy', $policy);
        $publication->protectWith(null)->save();
        $this->get('/read/oembed.json?url='.urlencode($publication->url()))->assertStatus($domains === '' || $domains === null ? 404 : 200);
        self::assertSame($domains !== '' && $domains !== null, str_contains((string) $this->get($publication->url())->getContent(), 'json+oembed'));
    }

    #[TestWith(['example.com; script-src *'])]
    #[TestWith(["example.com\nX: y"])]
    #[TestWith(['https://example.com/path'])]
    #[TestWith(["'unsafe-inline'"])]
    public function test_a_domain_that_is_none_is_refused(string $domain): void
    {
        config(['flipbook.embedding.domains' => [$domain]]);
        self::assertStringContainsString('is not a domain', $this->get($this->publication()->url())->assertServerError()->exception->getMessage());
    }

    public function test_pages_of_publishers_are_never_shown_in_other_sites(): void
    {
        $publication = $this->publication();
        $this->actingAs(new GenericUser(['id' => 'amal']));
        foreach (['/flipbook', '/flipbook/new', "/flipbook/publications/{$publication->id}/share"] as $page) {
            $this->get($page)->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        }
    }

    public function test_the_page_around_it_chooses_how_it_looks(): void
    {
        $publication = $this->publication();
        $usual = $this->given($publication->url().'?theme=dark&hide=share&origin=https://blog.test&lang=ar');
        self::assertSame(['auto', 'en', "flipbook:{$publication->id}"], [$usual['theme'], $usual['language'], $usual['resume']]);
        self::assertIsArray($usual['share']);
        self::assertArrayNotHasKey('embed', $usual);
        $this->flushSession();

        $changed = $this->given($publication->url().'?embed=1&theme=dark&hide=share,print,download,search,bar,sidebar,brand,source&origin=https://blog.test&lang=ar');
        self::assertSame(['dark', 'ar', null], [$changed['theme'], $changed['language'], $changed['resume']]);
        self::assertSame([false, false, false, false, false, false, null], array_map(static fn (string $part) => $changed[$part], ['share', 'print', 'download', 'search', 'bar', 'sidebar', 'brand']));
        self::assertSame(['origin' => 'https://blog.test'], $changed['embed']);
        self::assertNotEmpty($changed['source']);
    }

    #[TestWith(['theme=%22%3E&lang=../../x&origin=javascript:alert(1)&hide[]=share'])]
    #[TestWith(['theme[]=x&lang=xx&origin=https://a.test/path'])]
    #[TestWith(['lang=pages&origin=*'])]
    public function test_wishes_that_make_no_sense_change_nothing(string $query): void
    {
        $url = $this->publication()->url();
        $options = $this->given("$url?embed=1&$query");
        self::assertSame(['auto', 'en', null], [$options['theme'], $options['language'], $options['embed']['origin']]);
        self::assertIsArray($options['share']);
        // Out of the frame, to the publication.
        self::assertSame([$url, true], [$options['brand']['href'], $options['brand']['newWindow']]);
    }

    public function test_a_password_is_asked_for_outside(): void
    {
        $publication = $this->publication();
        $publication->protectWith('a long password')->save();
        $this->get($publication->url().'?embed=1&lang=ar')->assertOk()->assertDontSee('<form', false)->assertDontSee('data-flipbook', false)
            ->assertSee('dir="rtl"', false)->assertSee('href="'.$publication->url().'" target="_blank"', false);
    }

    public function test_other_programs_learn_how_to_show_it(): void
    {
        $publication = $this->publication('A "good" <issue>');
        $article = $publication->articles()->create(['title' => 'First', 'author' => 'Mona', 'first_page' => 2])->setRelation('publication', $publication);
        $ask = fn (string $url, string $more = '') => $this->get('/read/oembed.json?url='.urlencode($url).$more);

        $told = $ask($publication->url())->assertOk()->assertHeader('Access-Control-Allow-Origin', '*')->json();
        self::assertSame(['1.0', 'rich', 'A "good" <issue>', 960, 640, 1200], [$told['version'], $told['type'], $told['title'], $told['width'], $told['height'], $told['thumbnail_width']]);
        self::assertStringContainsString('src="'.$publication->url().'?embed=1" title="A &quot;good&quot; &lt;issue&gt;" width="960"', $told['html']);
        self::assertArrayNotHasKey('author_name', $told);
        $this->get($told['thumbnail_url'])->assertOk();

        $ask($article->url())->assertJson(['title' => 'First', 'author_name' => 'Mona']);
        self::assertStringContainsString('?page=2&amp;embed=1"', $ask($publication->url().'?page=2&utm=x#top')->json('html'));
        // Under another scheme, with a slash at the end, an old name, a short link.
        foreach ([str_replace('http:', 'https:', $publication->url()), $publication->url().'/', ShortLink::to($publication)->url()] as $url) {
            self::assertSame($told, $ask($url)->assertOk()->json());
        }
        $old = $publication->url();
        $publication->update(['slug' => 'other-name']);
        self::assertStringContainsString('/read/other-name?embed=1', $ask($old)->json('html'));

        $ask($publication->url(), '&maxwidth=480&maxheight=9999')->assertJson(['width' => 480, 'height' => 320]);
        $ask($publication->url(), '&maxwidth=1&maxheight=-5')->assertJson(['width' => 200, 'height' => 200]);
        $ask($publication->url(), '&maxwidth=x&maxheight[]=1')->assertJson(['width' => 960, 'height' => 640]);
        $ask($publication->url(), '&format=xml')->assertStatus(501);
        foreach ([url('/'), url('/read/missing'), url('/read/'), $publication->url().'/missing', $publication->url().'/first/more', 'http://elsewhere.test/read/other-name', url('/s/zzzz'), '%00', ''] as $url) {
            $ask($url)->assertNotFound();
        }
        $this->get('/read/oembed.json')->assertNotFound();
        $this->get('/read/oembed.json?url[]=x')->assertNotFound();
    }

    public function test_what_only_some_may_read_does_not_exist_for_other_programs(): void
    {
        $publication = $this->publication();
        $this->actingAs(new GenericUser(['id' => 'amal']));
        $short = ShortLink::to($publication)->url();
        foreach ([['state' => 'draft'], ['state' => 'private'], ['state' => 'published', 'published_at' => now()->addHour()->getTimestamp()], ['state' => 'published', 'password_hash' => 'x']] as $change) {
            $publication->forceFill($change)->save();
            foreach ([$publication->url(), $short] as $url) {
                $this->get('/read/oembed.json?url='.urlencode($url))->assertNotFound()->assertDontSee('Issue');
            }
        }
    }

    public function test_publishers_copy_the_code(): void
    {
        $publication = $this->publication('A "good" <issue>');
        $page = (string) $this->actingAs(new GenericUser(['id' => 'amal']))->get("/flipbook/publications/{$publication->id}/share")->assertOk()->getContent();
        self::assertSame(3, substr_count($page, 'class="code"'));
        preg_match_all('~<textarea[^>]*class="code"[^>]*>(.*?)</textarea>~s', $page, $m);
        $codes = array_map(html_entity_decode(...), $m[1]);
        self::assertStringStartsWith('<iframe src="'.$publication->url().'?embed=1" title="A &quot;good&quot; &lt;issue&gt;"', $codes[0]);
        self::assertStringContainsString('data-flipbook-mode="popup">A &quot;good&quot; &lt;issue&gt;</a>', $codes[1]);
        self::assertStringEndsWith('<script src="http://localhost/vendor/flipbook/embed.js" async></script>', $codes[1]);
        self::assertStringContainsString('src="'.$publication->url().'/cover.jpg" alt="A &quot;good&quot;', $codes[2]);
        $this->get($publication->url().'/cover.jpg')->assertRedirect("http://localhost/flipbook/versions/{$publication->current_version_id}/files/cover.jpg");

        config(['flipbook.embedding.domains' => '']);
        $this->app->forgetInstance('router');
        self::assertStringNotContainsString('class="code"', (string) $this->get("/flipbook/publications/{$publication->id}/share")->getContent());
    }

    /** @return array<string, mixed> what the viewer is given */
    private function given(string $url): array
    {
        preg_match('/data-flipbook="([^"]+)"/', (string) $this->get($url)->assertOk()->getContent(), $m);

        return json_decode(html_entity_decode($m[1]), true, flags: JSON_THROW_ON_ERROR);
    }

    private function publication(string $title = 'Issue'): Publication
    {
        $publication = (new Publication(['title' => $title]))->publish();
        $publication->save();
        $version = $this->upload(__FILE__, 'books', $publication);
        $files = ['cover_path' => $version->pathFor('cover.jpg'), 'share_path' => $version->pathFor('share.jpg')];
        foreach ($files as $path) {
            Storage::disk('books')->put($path, 'picture');
        }
        $version->forceFill($files + ['status' => 'ready', 'step' => null, 'page_count' => 4])->save();
        $publication->currentVersion()->associate($version)->save();

        return $publication;
    }
}
