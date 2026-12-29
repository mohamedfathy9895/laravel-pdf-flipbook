<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Events\PublicationPublished;
use FlipbookKit\Http\Access;
use FlipbookKit\Http\Passwords;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\PublicationState;
use FlipbookKit\Models\ShortLink;
use FlipbookKit\Models\Version;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

/** Who may read a publication: its state, its date and its password, on every route. */
final class AccessTest extends ProcessingTestCase
{
    private const PASSWORD = 'open sesame';

    protected function setUp(): void
    {
        parent::setUp();
        Gate::define(Access::PUBLISH, static fn (GenericUser $user, ?Publication $publication = null): bool => $user->id === 'amal');
        Gate::define(Access::READ_PRIVATE, static fn (GenericUser $user, Publication $publication): bool => $user->id === 'member');
        $this->publishAssets();
    }

    /** @return iterable<string, array{string, bool, list<string>}> who may read: "guest", "reader", "member" and "amal", the publisher */
    public static function states(): iterable
    {
        yield 'draft' => ['draft', false, ['amal']];
        yield 'scheduled' => ['scheduled', false, ['amal']];
        yield 'published' => ['published', false, ['guest', 'reader', 'member', 'amal']];
        yield 'private' => ['private', false, ['member', 'amal']];
        yield 'draft with a password' => ['draft', true, ['amal']];
        yield 'scheduled with a password' => ['scheduled', true, ['amal']];
        yield 'published with a password' => ['published', true, ['amal']];
        yield 'private with a password' => ['private', true, ['amal']];
    }

    /** @param list<string> $allowed */
    #[DataProvider('states')]
    public function test_every_state_on_every_route(string $state, bool $password, array $allowed): void
    {
        $version = $this->version($state, $password ? self::PASSWORD : null);
        $article = $version->publication->articles()->firstOrFail();
        $version->publication->leadForm()->create(['active' => true, 'required' => false]);
        foreach (['guest', 'reader', 'member', 'amal'] as $who) {
            foreach ([$version->publication->url(), $article->url()] as $read) {
                $this->as($who);
                $may = in_array($who, $allowed, true);
                foreach ($this->filesOf($version) as $address) {
                    self::assertSame($may ? 200 : 404, $this->get($address)->getStatusCode(), "$who: $address");
                }
                $new = $this->postJson("/flipbook/publications/{$version->publication_id}/links");
                self::assertSame($may ? 200 : 404, $new->getStatusCode(), "$who: new short link");
                $new = $this->postJson("/flipbook/publications/{$version->publication_id}/quotes", ['version' => $version->id, 'page' => 1, 'first' => 0, 'last' => 0]);
                self::assertSame($may ? 200 : 404, $new->getStatusCode(), "$who: new quote");
                $this->app->make('cache')->flush();
                $sent = $this->postJson("/flipbook/publications/{$version->publication_id}/leads", ['email' => 'a@example.com']);
                self::assertSame($may ? 200 : 404, $sent->getStatusCode(), "$who: form");
                $visit = $this->postJson("/flipbook/versions/{$version->id}/visits", ['visit' => str_repeat('a', 32), 'pages' => [], 'last' => 1, 'seconds' => 0, 'actions' => []]);
                self::assertSame($may ? 200 : 404, $visit->getStatusCode(), "$who: visit");
                // Only those whom nothing but the password keeps out are told of it.
                $asked = $password && ! $may && ($state === 'published' || ($state === 'private' && $who === 'member'));
                $page = $this->get($read);
                $short = $this->get(ShortLink::to($version->publication, $read === $article->url() ? $article : null)->url());
                self::assertSame($may || $asked ? 302 : 404, $short->getStatusCode(), "$who: short link");
                self::assertSame($may || $asked, str_contains((string) $short->headers.$short->getContent(), $version->publication->slug), "$who: name");
                self::assertSame($may || $asked ? 200 : 404, $page->getStatusCode(), "$who: page");
                self::assertSame($asked, str_contains((string) $page->getContent(), 'type="password"'), "$who: form");
                self::assertSame($may, str_contains((string) $page->getContent(), 'data-flipbook'), "$who: viewer");
                $public = $state === 'published' && ! $password;
                if (! $may) {
                    $page->assertDontSee("versions/{$version->id}", false)->assertDontSee('First article')->assertDontSee('Secret excerpt')->assertDontSee('Secret video');
                }
                self::assertSame($public, str_contains((string) $page->getContent(), 'ld+json')
                    && str_contains((string) $page->getContent(), 'rel="canonical"'), "$who: search engines");
                self::assertSame($public ? 2 : 0, substr_count($this->get('/read/sitemap.xml')->assertOk()->streamedContent(), '<loc>'));
                self::assertSame($public, str_contains((string) $page->getContent(), 'og:'), "$who: preview");
                self::assertSame($public ? 200 : 404, $this->get('/read/oembed.json?url='.urlencode($read))->getStatusCode(), "$who: oembed");
                self::assertSame($may ? 302 : 404, $this->get("/read/{$version->publication->slug}/cover.jpg")->getStatusCode(), "$who: cover");
                self::assertSame($page->getStatusCode(), $this->get("$read?embed=1")->getStatusCode(), "$who: embedded");
                if ($may || $asked) {
                    self::assertSame($public ? null : 'noindex', $page->headers->get('X-Robots-Tag'));
                    // Even when it is public, as it has a form here.
                    self::assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
                }
                self::assertSame($may ? 303 : ($asked ? 422 : 404), $this->post($read, ['password' => 'wrong'])->getStatusCode(), "$who: answer");
                $this->app->make('cache')->flush();
            }
        }
    }

    public function test_no_route_is_forgotten_here(): void
    {
        $publishers = ['dashboard', 'publish', 'publications.edit', 'uploads.start', 'uploads.status', 'uploads.part', 'uploads.finish', 'uploads.cancel',
            'versions.status', 'versions.retry', 'versions.skip', 'versions.page-count', 'versions.page', 'versions.cover', 'versions.online', 'versions.destroy', 'publications.versions',
            'publications.show', 'publications.update', 'publications.destroy', 'publications.articles', 'publications.share', 'publications.videos', 'publications.statistics', 'statistics.export', 'statistics.forget', 'publications.leads', 'leads.form', 'leads.export', 'leads.retry', 'leads.destroy', 'videos.store', 'videos.update', 'videos.destroy',
            'articles.index', 'articles.store', 'articles.update', 'articles.destroy', 'articles.picture'];
        // Those of filesOf(), the page itself, and "check", which needs a signature.
        $readers = ['source', 'text', 'words', 'reading', 'search', 'quotes.create', 'files', 'read', 'unlock', 'article', 'article.unlock', 'sitemap', 'oembed', 'cover', 'articles.file', 'videos.file', 'links.create', 'leads.create', 'visits', 'short', 'check'];
        $names = collect(Route::getRoutes()->getRoutes())->map(static fn ($route): string => (string) $route->getName())
            ->filter(static fn (string $name): bool => str_starts_with($name, 'flipbook.'))
            ->map(static fn (string $name): string => substr($name, 9))->sort()->values()->all();
        $known = [...$publishers, ...$readers];
        sort($known);
        self::assertSame($known, $names, 'Add the new route to the tests of this class.');
    }

    public function test_publisher_routes_are_closed_to_readers(): void
    {
        $version = $this->version('published');
        $about = "/flipbook/versions/{$version->id}";
        $publication = "/flipbook/publications/{$version->publication_id}";
        $article = "/flipbook/articles/{$version->publication->articles()->firstOrFail()->id}";
        $video = "/flipbook/videos/{$version->hotspots()->firstOrFail()->id}";
        $lead = $version->publication->leads()->create(['email' => 'a@example.com', 'language' => 'en']);
        foreach (['guest' => 401, 'member' => 404] as $who => $status) {
            $this->as($who);
            foreach ([['GET', $publication], ['PATCH', $publication], ['GET', "$about/status"], ['POST', "$about/retry"], ['POST', "$about/skip"],
                ['POST', "$about/page-count"], ['POST', "$about/pages/1"], ['POST', "$about/cover"], ['POST', "$about/online"], ['DELETE', $about], ['GET', "$publication/pdf"], ['GET', "$publication/share"], ['GET', "$publication/videos"], ['GET', "$publication/statistics"], ['GET', "$publication/statistics.csv"], ['POST', "$publication/statistics/forget"],
                ['GET', "$publication/leads"], ['GET', "$publication/leads.csv"], ['POST', "$publication/form"], ['POST', "$publication/leads/retry"], ['POST', "/flipbook/leads/{$lead->id}/delete"], ['POST', "$publication/videos"], ['PATCH', $video], ['DELETE', $video],
                ['DELETE', $publication], ['GET', "$publication/articles.json"], ['GET', "$publication/articles"], ['POST', "$publication/articles"],
                ['PATCH', $article], ['DELETE', $article], ['POST', "$article/image"]] as [$method, $address]) {
                self::assertSame($status, $this->json($method, $address, ['state' => 'draft'])->getStatusCode(), "$who: $method $address");
            }
        }
        self::assertSame(PublicationState::Published, $version->publication->fresh()->stateNow());
        $this->as('amal')->getJson('/flipbook/publications/999')->assertNotFound();
    }

    public function test_the_site_says_who_may_read_private_publications_even_without_signing_in(): void
    {
        $version = $this->version('private');
        $source = "/flipbook/versions/{$version->id}/source";
        Gate::define(Access::READ_PRIVATE, static fn (?GenericUser $user, Publication $publication): bool => $publication->title === 'Test');
        $this->get($source)->assertOk();
    }

    public function test_private_publications_are_closed_without_that_gate(): void
    {
        $this->app->forgetInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
        Gate::clearResolvedInstances();
        $source = "/flipbook/versions/{$this->version('private')->id}/source";
        $this->get($source)->assertNotFound();
        $this->as('member')->get($source)->assertNotFound();
    }

    public function test_a_schedule_is_kept_to_the_second_in_every_time_zone(): void
    {
        config(['app.timezone' => 'Africa/Cairo']);
        date_default_timezone_set('Africa/Cairo');
        try {
            $this->travelTo('2027-03-01T04:00:00Z');
            $version = $this->version('draft');
            $this->change($version, ['state' => 'scheduled', 'published_at' => '2027-03-01T10:00:00+05:00'])
                ->assertOk()->assertJson(['state' => 'scheduled', 'published_at' => '2027-03-01T05:00:00Z']);
            $this->as('guest');
            $this->travelTo('2027-03-01T04:59:59Z');
            foreach ($this->filesOf($version) as $address) {
                $this->get($address)->assertNotFound();
            }
            $this->travelTo('2027-03-01T05:00:00Z');
            foreach ($this->filesOf($version) as $address) {
                $this->get($address)->assertOk();
            }
            $this->as('amal')->getJson("/flipbook/publications/{$version->publication_id}")->assertJson(['state' => 'published']);
        } finally {
            date_default_timezone_set('UTC');
        }
    }

    public function test_the_first_date_stays_when_it_is_published_again(): void
    {
        $this->travelTo('2027-03-01T05:00:00Z');
        $version = $this->version('draft');
        $told = [];
        Event::listen(PublicationPublished::class, static function (PublicationPublished $event) use (&$told): void {
            $told[] = gmdate('Y-m', (int) $event->publication->published_at);
        });
        $this->change($version, ['state' => 'published'])->assertJson(['published_at' => '2027-03-01T05:00:00Z']);
        $this->travelTo('2027-04-01T05:00:00Z');
        $this->change($version, ['state' => 'draft'])->assertJson(['state' => 'draft']);
        $this->change($version, ['state' => 'published'])->assertJson(['published_at' => '2027-03-01T05:00:00Z']);
        $this->change($version, ['state' => 'published', 'published_at' => '2020-01-01T00:00:00Z'])->assertJson(['published_at' => '2020-01-01T00:00:00Z']);

        $this->change($version, ['state' => 'scheduled', 'published_at' => '2028-01-01T00:00:00Z'])->assertJson(['state' => 'scheduled']);
        $this->change($version, ['state' => 'published'])->assertJson(['state' => 'published', 'published_at' => '2027-04-01T05:00:00Z']);
        $this->change($version, ['title' => 'New'])->assertOk();
        self::assertSame(['2027-03', '2027-03', '2020-01', '2028-01', '2027-04'], $told);
    }

    /** @param array<string, mixed> $input */
    #[TestWith([['state' => 'gone'], 'state'])]
    #[TestWith([['state' => null], 'state'])]
    #[TestWith([['state' => 'scheduled'], 'published_at'])]
    #[TestWith([['state' => 'scheduled', 'published_at' => '2020-01-01T00:00:00Z'], 'published_at'])]
    #[TestWith([['state' => 'scheduled', 'published_at' => '2099-01-01T00:00:00'], 'published_at'])]
    #[TestWith([['state' => 'scheduled', 'published_at' => ['2099']], 'published_at'])]
    #[TestWith([['state' => 'published', 'published_at' => '2099-01-01T00:00:00Z'], 'published_at'])]
    #[TestWith([['state' => 'published', 'published_at' => '1900-01-01T00:00:00Z'], 'published_at'])]
    #[TestWith([['published_at' => '2099-01-01T00:00:00Z'], 'published_at'])]
    #[TestWith([['title' => ''], 'title'])]
    #[TestWith([['direction' => 'up'], 'direction'])]
    #[TestWith([['password' => 'short'], 'password'])]
    #[TestWith([['password' => "nothing\0after"], 'password'])]
    #[TestWith([['password' => 'كلمة مرور طويلة جدا لا تتسع لها البايتات المتاحة'], 'password'])]
    public function test_settings_that_make_no_sense_are_refused(array $input, string $field): void
    {
        $version = $this->version('draft');
        $this->change($version, $input)->assertUnprocessable()->assertJsonValidationErrorFor($field);
        self::assertSame([PublicationState::Draft, null, null, 'Test'], array_values($version->publication->fresh()->only(['state', 'published_at', 'password_hash', 'title'])));
    }

    public function test_only_what_is_given_is_changed(): void
    {
        $version = $this->version('published', self::PASSWORD);
        $answer = $this->change($version, ['title' => 'New', 'direction' => 'rtl'])->assertOk()
            ->assertJson(['title' => 'New', 'direction' => 'rtl', 'slug' => 'test', 'state' => 'published', 'has_password' => true]);
        self::assertStringNotContainsString('$2y$', (string) $answer->getContent());
        self::assertStringNotContainsString('$2y$', $version->publication->fresh()->toJson());
        $this->change($version, ['password' => null])->assertJson(['has_password' => false, 'title' => 'New']);
        $this->change($version, ['password' => '      '])->assertJson(['has_password' => false]);
    }

    public function test_the_right_password_opens_everything_of_this_publication(): void
    {
        $version = $this->version('published', self::PASSWORD);
        $other = $this->version('published', self::PASSWORD, 'Other');
        $page = '/read/test?page=2';
        $this->get($page)->assertOk()->assertSee('<title>Test</title>', false)->assertSee('protected by a password');
        $this->post($page, ['password' => 'wrong'])->assertUnprocessable()->assertSee('not right')->assertSee('aria-invalid', false)->assertDontSee('value="wrong"', false);
        $this->post($page, ['password' => ['x']])->assertUnprocessable();
        $this->post($page)->assertUnprocessable();
        $session = session()->getId();
        $this->post($page, ['password' => self::PASSWORD])->assertStatus(303)->assertRedirect('http://localhost/read/test?page=2');
        self::assertNotSame($session, session()->getId());

        $this->get($page)->assertOk()->assertSee('data-flipbook', false)->assertHeader('X-Robots-Tag', 'noindex');
        foreach ($this->filesOf($version) as $address) {
            $this->get($address)->assertOk();
        }
        foreach ($this->filesOf($other) as $address) {
            $this->get($address)->assertNotFound();
        }
        $this->get('/read/other')->assertSee('type="password"', false);

        // It opens no draft, and not after a change either.
        $version->publication->fresh()->forceFill(['state' => 'draft'])->save();
        $this->get("/flipbook/versions/{$version->id}/source")->assertNotFound();
        $version->publication->fresh()->publish()->save();
        $this->get("/flipbook/versions/{$version->id}/source")->assertOk();
        $version->publication->fresh()->protectWith(self::PASSWORD)->save();
        $this->get("/flipbook/versions/{$version->id}/source")->assertNotFound();
        $this->get($page)->assertSee('type="password"', false);
    }

    public function test_guessing_is_slowed_down(): void
    {
        $this->travelTo('2027-03-01T05:00:00Z');
        $this->version('published', self::PASSWORD);
        $this->version('published', self::PASSWORD, 'Other');
        $try = fn (string $password, string $page = 'test', string $ip = '10.0.0.1') => $this
            ->withServerVariables(['REMOTE_ADDR' => $ip])->post("/read/$page", ['password' => $password]);
        for ($i = 0; $i < Passwords::ATTEMPTS; $i++) {
            $try("wrong $i")->assertUnprocessable();
        }
        $try(self::PASSWORD)->assertTooManyRequests()->assertHeader('Retry-After', '60')->assertSee('60 seconds')->assertSee('type="password"', false);
        $this->get('/read/test')->assertDontSee('data-flipbook', false);
        $try('wrong', 'other')->assertUnprocessable();
        $try('wrong', ip: '10.0.0.2')->assertUnprocessable();
        $this->travel(61)->seconds();
        $try(self::PASSWORD)->assertStatus(303);
    }

    public function test_an_upload_says_whether_it_becomes_public(): void
    {
        $this->as('amal');
        $pdf = (string) file_get_contents($this->pdf(['one']));
        foreach ([[null, 'draft'], ['published', 'published'], ['private', 'private']] as $i => [$given, $state]) {
            $id = $this->postJson('/flipbook/uploads', ['name' => "$i.pdf", 'bytes' => strlen($pdf), 'state' => $given])->assertOk()->json('id');
            $this->post("/flipbook/uploads/$id/parts/0", ['sha256' => hash('sha256', $pdf),
                'part' => \Illuminate\Http\UploadedFile::fake()->createWithContent('part', $pdf)])->assertOk();
            $this->postJson("/flipbook/uploads/$id/finish", ['sha256' => hash('sha256', $pdf)])->assertCreated()
                ->assertJsonPath('version.publication.state', $state);
        }
        $this->postJson('/flipbook/uploads', ['name' => 'x.pdf', 'bytes' => 9, 'state' => 'scheduled'])->assertUnprocessable();
    }

    public function test_the_stored_state_is_never_scheduled(): void
    {
        self::assertSame(PublicationState::Draft, Publication::create(['title' => 'New'])->stateNow());
        $this->expectException(InvalidArgumentException::class);
        Publication::create(['title' => 'New', 'state' => 'scheduled']);
    }

    private function version(string $state, ?string $password = null, string $title = 'Test'): Version
    {
        $publication = new Publication(['title' => $title]);
        match ($state) {
            'published' => $publication->publish(),
            'scheduled' => $publication->publish(now()->addHour()),
            default => $publication->state = PublicationState::from($state),
        };
        $publication->protectWith($password)->save();
        // As if it had been processed, which takes long and is tested elsewhere.
        $version = $this->upload(__FILE__, 'books', $publication);
        $files = ['cover_path' => $version->pathFor('cover.jpg'), 'share_path' => $version->pathFor('share.jpg')];
        foreach ($files as $path) {
            Storage::disk('books')->put($path, 'picture');
        }
        $version->forceFill($files + ['status' => 'ready', 'step' => null, 'page_count' => 1, 'text_source' => 'server'])->save();
        $version->pages()->create(['number' => 1, 'width' => 600, 'height' => 800, 'quality' => 'good', 'text' => 'one', 'search' => 'one', 'lines' => [[['one', 0, 0, 100, 20]]]]);
        $publication->currentVersion()->associate($version)->save();
        $article = $publication->articles()->create(['title' => 'First article', 'excerpt' => 'Secret excerpt', 'first_page' => 1]);
        Storage::disk('books')->put('article.jpg', 'picture');
        $version->hotspots()->create(['page' => 1, 'x' => 0, 'y' => 0, 'width' => 1, 'height' => 1, 'title' => 'Secret video', 'provider' => 'file'])
            ->forceFill(['video' => 'article.jpg', 'disk' => 'books'])->save();
        $article->forceFill(['image_disk' => 'books', 'image_path' => 'article.jpg', 'share_path' => 'article.jpg'])->save();

        return $version;
    }

    /** @return list<string> every address that gives readers something of a version */
    private function filesOf(Version $version): array
    {
        self::assertNotNull($version->cover_path);
        self::assertNotNull($version->share_path);
        $about = "/flipbook/versions/{$version->id}";

        $article = "/flipbook/articles/{$version->publication->articles()->firstOrFail()->id}";

        return ["/flipbook/videos/{$version->hotspots()->firstOrFail()->id}/file", "$article/image.jpg", "$article/share.jpg", "$about/source", "$about/pages/1/text", "$about/pages/1/words", "$about/pages/1/reading", "$about/search?q=one", "$about/files/document.pdf", "$about/files/document.pdf?download=1",
            "$about/files/cover.jpg", "$about/files/share.jpg"];
    }

    private function as(string $who): self
    {
        $this->app->make('auth')->forgetGuards();

        return $who === 'guest' ? $this : $this->actingAs(new GenericUser(['id' => $who]));
    }

    /** @param array<string, mixed> $input */
    private function change(Version $version, array $input): \Illuminate\Testing\TestResponse
    {
        return $this->as('amal')->patchJson("/flipbook/publications/{$version->publication_id}", $input);
    }
}
