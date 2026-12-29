<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Http\Access;
use FlipbookKit\Http\Assets;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Version;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;

/** The reading page, the page with the upload form, and what they load. */
final class PagesTest extends ProcessingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Gate::define(Access::PUBLISH, static fn (GenericUser $user, ?Publication $publication = null): bool => $user->id === 'amal');
        $this->publishAssets();
    }

    public function test_a_publication_is_read_under_its_name(): void
    {
        $version = $this->ready('Spring <issue> & "more"', 'ltr');
        config(['app.name' => 'The Site']);

        $page = $this->get(route('flipbook.read', $version->publication->slug))->assertOk()
            ->assertSee('<title>Spring &lt;issue&gt; &amp; &quot;more&quot;</title>', false)->assertSee('<html lang="en" dir="ltr">', false);
        $options = $this->given($page->getContent());
        self::assertSame([
            'source' => "http://localhost/flipbook/versions/{$version->id}/source",
            'text' => "http://localhost/flipbook/versions/{$version->id}/pages/{page}/text",
            'search' => "http://localhost/flipbook/versions/{$version->id}/search",
            'words' => "http://localhost/flipbook/versions/{$version->id}/pages/{page}/words",
            'reading' => "http://localhost/flipbook/versions/{$version->id}/pages/{page}/reading",
            'quotes' => ['url' => "http://localhost/flipbook/publications/{$version->publication_id}", 'version' => $version->id],
            'marks' => [], 'notice' => null, 'statistics' => ['url' => "http://localhost/flipbook/versions/{$version->id}/visits", 'article' => null], 'resume' => "flipbook:{$version->publication_id}",
            'title' => 'Spring <issue> & "more"', 'page' => 1, 'direction' => 'ltr', 'language' => 'en', 'theme' => 'auto',
            'brand' => ['name' => 'The Site', 'href' => 'http://localhost'], 'print' => true,
            'download' => "http://localhost/flipbook/versions/{$version->id}/files/document.pdf?download=1",
            'share' => ['url' => $version->publication->url(), 'text' => 'Spring <issue> & "more"',
                'short' => ['url' => "http://localhost/flipbook/publications/{$version->publication_id}", 'article' => null]],
        ], $options);
        $this->get($options['source'])->assertOk();
        self::assertDoesNotMatchRegularExpression('~<script(?![^>]*\ssrc=| type="application/ld)|<style|\sstyle=|\son\w+=~', (string) $page->getContent(), 'a strict content policy allows nothing inside the page');
        preg_match_all('~(?:src|href)="http://localhost/(vendor/flipbook/[^?"]+)\?v=[0-9a-f]+"~', (string) $page->getContent(), $m);
        self::assertSame(['vendor/flipbook/pages.css', 'vendor/flipbook/flipbook.css', 'vendor/flipbook/read.js'], $m[1]);
    }

    public function test_an_arabic_publication_on_an_arabic_site(): void
    {
        $this->app->setLocale('ar');
        $version = $this->ready('العدد الأول', 'rtl');

        $page = $this->get('/read/'.rawurlencode('العدد-الأول'))->assertOk()->assertSee('<html lang="ar" dir="rtl">', false);
        $options = $this->given($page->getContent());
        self::assertSame(['العدد الأول', 'rtl', 'ar'], [$options['title'], $options['direction'], $options['language']]);
        self::assertSame($version->id, $version->publication->current_version_id);
    }

    public function test_the_page_follows_the_settings(): void
    {
        $version = $this->ready();
        config(['flipbook.reader' => ['name' => 'Press', 'logo' => '/logo.svg', 'theme' => 'dark', 'print' => false, 'download' => false]]);
        $page = $this->get(route('flipbook.read', $version->publication->slug))->assertDontSee('download=1');
        $options = $this->given($page->getContent());
        self::assertSame(['name' => 'Press', 'href' => 'http://localhost', 'logo' => 'http://localhost/logo.svg'], $options['brand']);
        self::assertSame(['dark', false, false], [$options['theme'], $options['print'], $options['download']]);

        // Settings that were published before these were added.
        config(['flipbook.reader' => null]);
        self::assertTrue($this->given($this->get(route('flipbook.read', $version->publication->slug))->getContent())['print']);
    }

    public function test_only_what_is_online_has_a_page(): void
    {
        $version = $this->upload(disk: 'books');
        $address = route('flipbook.read', $version->publication->slug);
        $this->get($address)->assertNotFound();
        $this->actingAs(new GenericUser(['id' => 'amal']))->get($address)->assertNotFound();
        $this->process($version);
        $this->get($address)->assertOk();
        $this->get('/read/something-else')->assertNotFound();
    }

    public function test_the_site_can_have_its_own_page_at_the_address(): void
    {
        Route::get('read/{publication}', static fn (string $publication): string => "Our page for $publication");
        $this->get('/read/spring')->assertOk()->assertSee('Our page for spring');
    }

    public function test_the_text_of_a_page_is_given_to_those_who_may_read_it(): void
    {
        $version = $this->ready();
        $url = "/flipbook/versions/{$version->id}/pages";
        $this->getJson("$url/2/text")->assertOk()->assertExactJson(['text' => 'two'])->assertHeader('Cache-Control', 'no-cache, private');
        $this->getJson("$url/4/text")->assertNotFound();
        $version->pages()->where('number', 2)->update(['quality' => 'unreadable']);
        $this->getJson("$url/2/text")->assertExactJson(['text' => '']);

        Publication::query()->update(['current_version_id' => null]);
        $this->getJson("$url/1/text")->assertNotFound();
        $this->actingAs(new GenericUser(['id' => 'reader']))->getJson("$url/1/text")->assertNotFound();
        $this->actingAs(new GenericUser(['id' => 'amal']))->getJson("$url/1/text")->assertOk();
    }

    public function test_without_text_the_browser_reads_the_pdf(): void
    {
        $version = $this->ready();
        $version->forceFill(['text_source' => null])->save();
        self::assertNull($this->given($this->get(route('flipbook.read', $version->publication->slug))->getContent())['text']);
    }

    #[TestWith(['Spring issue', 'attachment; filename="Spring issue.pdf"'])]
    #[TestWith(['a/b\\c "100%"', 'attachment; filename="a-b-c \\"100_\\".pdf"; filename*=utf-8\'\'a-b-c%20%22100%25%22.pdf'])]
    #[TestWith(["العدد\n1", 'attachment; filename=_-1.pdf; filename*=utf-8\'\'%D8%A7%D9%84%D8%B9%D8%AF%D8%AF-1.pdf'])]
    public function test_a_download_is_named_after_the_publication(string $title, string $expected): void
    {
        $version = $this->ready($title);
        $url = "/flipbook/versions/{$version->id}/files/document.pdf";
        $this->get("$url?download=1")->assertOk()->assertHeader('Content-Disposition', $expected);
        $this->get($url)->assertHeader('Content-Disposition', 'inline');
    }

    public function test_the_original_is_for_publishers_only(): void
    {
        config(['flipbook.compression.above_megabytes' => 0]);
        $this->process($version = $this->upload(\FlipbookKit\Tests\Support\PhotoPdf::save($this->file()), 'books'));
        self::assertNotNull($version->refresh()->web_path);
        $links = ["/flipbook/versions/{$version->id}/source?original=1", "/flipbook/versions/{$version->id}/files/original.pdf"];
        foreach ($links as $link) {
            $this->get($link)->assertNotFound();
        }
        $this->actingAs(new GenericUser(['id' => 'reader']));
        foreach ($links as $link) {
            $this->get($link)->assertNotFound();
        }
        $this->actingAs(new GenericUser(['id' => 'amal']));
        $source = $this->getJson($links[0])->assertOk()->assertJson(['bytes' => $version->original_bytes]);
        self::assertSame(Storage::disk('books')->get($version->original_path), $this->get($source->json('url'))->assertOk()->streamedContent());
    }

    public function test_only_publishers_see_the_form(): void
    {
        Route::get('login', static fn (): string => 'Sign in')->name('login');
        $this->get('/flipbook/new')->assertRedirect('/login');
        $this->actingAs(new GenericUser(['id' => 'reader']))->get('/flipbook/new')->assertForbidden();
        $page = $this->actingAs(new GenericUser(['id' => 'amal']))->get('/flipbook/new')->assertOk()->assertSee('Up to 200 MB and 1000 pages.');
        self::assertSame('http://localhost/flipbook', $this->given($page->getContent())['url']);

        $this->app->setLocale('ar');
        $this->get('/flipbook/new')->assertOk()->assertSee('رفع ملف PDF')->assertDontSee('flipbook::');
    }

    public function test_livewire_and_inertia_load_the_whole_page(): void
    {
        $this->ready('Spring issue');
        foreach (['/flipbook', '/flipbook/new', '/read/spring-issue?page=2&quote=%22a'] as $address) {
            $this->withHeaders(['X-Livewire-Navigate' => '1'])->get($address)->assertOk()
                ->assertSee('<meta http-equiv="refresh" content="0; url=http://localhost'.e($address).'">', false)
                ->assertDontSee('stylesheet');
            $this->flushHeaders()->withHeaders(['X-Inertia' => 'true'])->get($address)->assertStatus(409)
                ->assertHeader('X-Inertia-Location', "http://localhost$address");
            $this->flushHeaders();
        }
        $this->get('/read/spring-issue')->assertOk()->assertSee('stylesheet');
    }

    public function test_both_languages_have_the_same_texts(): void
    {
        foreach (['pages', 'processing', 'rejections', 'uploads'] as $file) {
            $keys = static fn (string $language): array => array_keys(\Illuminate\Support\Arr::dot(require __DIR__."/../../lang/$language/$file.php"));
            self::assertSame($keys('en'), $keys('ar'), $file);
        }
    }

    public function test_the_publisher_is_told_where_it_can_be_read(): void
    {
        $version = $this->ready('Spring issue');
        $this->actingAs(new GenericUser(['id' => 'amal']))->getJson("/flipbook/versions/{$version->id}/status")
            ->assertJson(['publication' => ['url' => 'http://localhost/read/spring-issue']]);
    }

    public function test_scripts_that_were_not_published_are_noticed(): void
    {
        $assets = app(Assets::class);
        self::assertSame([], $assets->outdated());
        $first = $assets->url('read.js');
        $folder = public_path(Assets::FOLDER);
        touch("$folder/flipbook.js", time() + 60);
        self::assertNotSame($first, app()->make(Assets::class)->url('read.js'), 'all addresses change when one file does');

        file_put_contents("$folder/flipbook.js", 'old');
        unlink("$folder/read.js");
        self::assertSame(['flipbook.js', 'read.js'], $assets->outdated());
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('vendor:publish --tag=flipbook-assets');
        $assets->url('read.js');
    }

    private function ready(string $title = 'Test', string $direction = 'ltr'): Version
    {
        $this->process($version = $this->upload(disk: 'books', publication: Publication::create(['title' => $title, 'direction' => $direction, 'state' => 'published'])));

        return $version->refresh();
    }

    /** @return array<string, mixed> */
    private function given(string|false $page): array
    {
        self::assertSame(1, preg_match('~data-flipbook="([^"]*)"~', (string) $page, $m));

        return json_decode(html_entity_decode($m[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);
    }
}
