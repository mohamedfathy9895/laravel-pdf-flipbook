<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Http\Access;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Redirect;
use FlipbookKit\Models\Version;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;

/** Addresses that change, and what search engines get. */
final class AddressTest extends ProcessingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Gate::define(Access::PUBLISH, static fn (GenericUser $user, ?Publication $publication = null): bool => $user->id === 'amal');
        $this->publishAssets();
    }

    public function test_every_old_address_leads_straight_to_the_new_one(): void
    {
        $version = $this->ready('Spring');
        $article = $version->publication->articles()->create(['title' => 'Nile', 'first_page' => 2]);
        $this->change($version, ['slug' => 'Spring 2027!'])->assertOk()->assertJson(['slug' => 'spring-2027', 'url' => 'http://localhost/read/spring-2027']);
        $this->change($version, ['slug' => 'الربيع'])->assertOk();
        $this->amal()->patchJson("/flipbook/articles/{$article->id}", ['slug' => 'the-nile'])->assertJson(['slug' => 'the-nile']);
        $this->patchJson("/flipbook/articles/{$article->id}", ['slug' => 'river'])->assertJson(['slug' => 'river']);

        $new = 'http://localhost/read/'.rawurlencode('الربيع');
        foreach (['spring', 'spring-2027'] as $old) {
            $this->get("/read/$old")->assertStatus(301)->assertHeader('Location', $new)->assertHeader('Cache-Control', 'no-cache, private');
            $this->get("/read/$old?page=5")->assertHeader('Location', "$new?page=5");
            foreach (['nile', 'the-nile', 'river'] as $name) {
                $this->get("/read/$old/$name")->assertStatus(301)->assertHeader('Location', "$new/river");
            }
        }
        $this->get("$new/nile")->assertStatus(301)->assertHeader('Location', "$new/river");
        $this->get("$new/river")->assertOk();
        $this->get('/read/spring/gone')->assertNotFound();
    }

    public function test_an_old_name_can_come_back(): void
    {
        $version = $this->ready('Spring');
        foreach (['summer', 'spring', 'summer', 'spring'] as $name) {
            $this->change($version, ['slug' => $name])->assertOk();
        }
        $this->get('/read/spring')->assertOk();
        $this->get('/read/summer')->assertRedirect('/read/spring');
        self::assertSame(['summer'], Redirect::query()->pluck('slug')->all());
    }

    public function test_nobody_gets_an_address_that_led_to_something_else(): void
    {
        $spring = $this->ready('Spring');
        $this->change($spring, ['slug' => 'summer']);
        $other = $this->ready('Spring');
        self::assertSame('spring-2', $other->publication->slug);
        foreach (['spring', 'Summer', '???', ''] as $name) {
            $this->change($other, ['slug' => $name])->assertUnprocessable()->assertJsonValidationErrorFor('slug');
        }
        $this->change($other, ['slug' => 'spring-2', 'title' => 'New'])->assertOk();
        self::assertSame(1, Redirect::query()->count());

        // Articles share names only with those of the same publication.
        $a = $spring->publication->articles()->create(['title' => 'Nile', 'first_page' => 1]);
        $a->update(['slug' => 'river']);
        self::assertSame('nile-2', $spring->publication->articles()->create(['title' => 'Nile', 'first_page' => 1])->slug);
        self::assertSame('nile', $other->publication->articles()->create(['title' => 'Nile', 'first_page' => 1])->slug);

        $spring->publication->delete();
        self::assertSame(0, Redirect::query()->count());
        $this->change($other, ['slug' => 'spring'])->assertOk();
    }

    public function test_an_old_address_tells_nothing_to_those_who_may_not_read(): void
    {
        $version = $this->ready('Spring');
        $this->change($version, ['slug' => 'secret-name', 'state' => 'draft']);
        $this->app->make('auth')->forgetGuards();
        $this->get('/read/spring')->assertNotFound();
        $version->publication->fresh()->publish()->protectWith('open sesame')->save();
        $this->get('/read/spring')->assertOk()->assertSee('type="password"', false)->assertDontSee('secret-name');
        $this->post('/read/spring', ['password' => 'open sesame'])->assertStatus(303);
        $this->get('/read/spring')->assertRedirect('/read/secret-name');
    }

    public function test_search_engines_get_one_address_and_valid_data(): void
    {
        $this->travelTo('2027-03-01T05:00:00Z');
        config(['app.name' => 'The </script> & Site']);
        $version = $this->ready('Spring');
        $version->publication->articles()->create(['title' => 'A <b> & "c"', 'author' => 'Mona', 'section' => 'Travel', 'excerpt' => 'Slowly.', 'first_page' => 2, 'last_page' => 3]);
        $page = (string) $this->get('/read/spring/a-b-c?page=3')->assertSee('<link rel="canonical" href="http://localhost/read/spring/a-b-c">', false)->getContent();
        self::assertSame([
            '@context' => 'https://schema.org', '@type' => 'Article', 'headline' => 'A <b> & "c"', 'url' => 'http://localhost/read/spring/a-b-c',
            'mainEntityOfPage' => 'http://localhost/read/spring/a-b-c', 'description' => 'Slowly.', 'articleSection' => 'Travel',
            'author' => ['@type' => 'Person', 'name' => 'Mona'], 'pageStart' => 2, 'pageEnd' => 3,
            'datePublished' => '2027-03-01T05:00:00Z',
            'publisher' => ['@type' => 'Organization', 'name' => 'The </script> & Site', 'url' => 'http://localhost'],
            'dateModified' => '2027-03-01T05:00:00Z',
            'isPartOf' => ['@type' => 'PublicationIssue', 'name' => 'Spring', 'url' => 'http://localhost/read/spring'],
        ], $this->data($page));
        self::assertSame(['PublicationIssue', 'Spring'], array_values(array_intersect_key($this->data((string) $this->get('/read/spring')->getContent()), ['@type' => 1, 'name' => 1])));
    }

    public function test_the_sitemap_is_valid_and_lists_what_is_public(): void
    {
        $this->travelTo('2027-03-01T05:00:00Z');
        $this->ready('Spring')->publication->articles()->create(['title' => 'النيل', 'first_page' => 1]);
        $this->ready('Later')->publication->publish(now()->addHour())->save();
        Publication::create(['title' => 'Not processed', 'state' => 'published']);
        $read = function (): array {
            $xml = simplexml_load_string($this->get('/read/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->streamedContent());
            self::assertSame('http://www.sitemaps.org/schemas/sitemap/0.9', $xml->getNamespaces()['']);

            return array_map(static fn ($url): string => $url->loc.' '.$url->lastmod, iterator_to_array($xml->url, false));
        };
        self::assertSame(['http://localhost/read/spring 2027-03-01T05:00:00Z', 'http://localhost/read/spring/'.rawurlencode('النيل').' 2027-03-01T05:00:00Z'], $read());
        $this->travel(1)->hours();
        self::assertCount(3, $read());
    }

    /** @return array<string, mixed> */
    private function data(string $page): array
    {
        self::assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $page, $m));

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }

    private function amal(): self
    {
        return $this->actingAs(new GenericUser(['id' => 'amal']));
    }

    /** @param array<string, mixed> $input */
    private function change(Version $version, array $input): TestResponse
    {
        return $this->amal()->patchJson("/flipbook/publications/{$version->publication_id}", $input);
    }

    /** As if it had been processed. */
    private function ready(string $title): Version
    {
        $publication = Publication::create(['title' => $title, 'state' => 'published']);
        $version = $this->upload(__FILE__, 'books', $publication);
        $version->forceFill(['status' => 'ready', 'step' => null, 'page_count' => 10])->save();
        $publication->currentVersion()->associate($version)->save();

        return $version;
    }
}
