<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Http\Access;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\ShortLink;
use FlipbookKit\Models\Version;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/** Short links, and what publishers pass on. */
final class ShareTest extends ProcessingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Gate::define(Access::PUBLISH, static fn (GenericUser $user, ?Publication $publication = null): bool => $user->id === 'amal');
        $this->publishAssets();
    }

    public function test_each_place_has_one_short_link(): void
    {
        $publication = $this->ready('Spring')->publication;
        $article = $publication->articles()->create(['title' => 'Nile', 'first_page' => 2]);
        $targets = [];
        foreach ([[], ['page' => 3], ['article' => $article->id], ['article' => $article->id, 'page' => 3]] as $given) {
            $url = $this->postJson("/flipbook/publications/{$publication->id}/links", $given)->assertOk()->json('url');
            self::assertMatchesRegularExpression('~^http://localhost/s/[2-9a-z]{7}$~', $url);
            self::assertSame($url, $this->postJson("/flipbook/publications/{$publication->id}/links", $given)->json('url'));
            $targets[] = $this->get(strtoupper(basename($url)) === basename($url) ? $url : '/s/'.strtoupper(basename($url)))
                ->assertStatus(302)->assertHeader('X-Robots-Tag', 'noindex')->headers->get('Location');
        }
        self::assertSame(['http://localhost/read/spring', 'http://localhost/read/spring?page=3', 'http://localhost/read/spring/nile', 'http://localhost/read/spring/nile?page=3'], $targets);
        self::assertSame(4, ShortLink::query()->count());
    }

    public function test_links_only_lead_to_places_that_exist_on_this_site(): void
    {
        $publication = $this->ready('Spring')->publication;
        $other = $this->ready('Other')->publication->articles()->create(['title' => 'Elsewhere', 'first_page' => 1]);
        $links = "/flipbook/publications/{$publication->id}/links";
        foreach ([['page' => 0], ['page' => 11], ['page' => 'https://evil.example'], ['article' => 'x']] as $wrong) {
            $this->postJson($links, $wrong)->assertUnprocessable();
        }
        $this->postJson($links, ['article' => $other->id])->assertNotFound();
        $this->postJson('/flipbook/publications/999/links')->assertNotFound();
        $this->get('/s/gone')->assertNotFound();
        $this->postJson($links, ['url' => 'https://evil.example', 'target' => 'https://evil.example'])->assertOk();
        self::assertSame(['all'], ShortLink::query()->pluck('target')->all());
        $code = ShortLink::query()->value('code');
        $this->get("/s/$code?url=https://evil.example&page=//evil.example")->assertRedirect('http://localhost/read/spring');
    }

    public function test_links_survive_other_names_and_the_end_of_an_article(): void
    {
        $publication = $this->ready('Spring')->publication;
        $article = $publication->articles()->create(['title' => 'Nile', 'first_page' => 2]);
        $url = ShortLink::to($publication, $article)->url();
        $publication->update(['slug' => 'summer']);
        $article->update(['slug' => 'river']);
        $this->get($url)->assertRedirect('http://localhost/read/summer/river');
        $article->delete();
        $this->get($url)->assertRedirect('http://localhost/read/summer');
        $publication->delete();
        $this->get($url)->assertNotFound();
        self::assertSame(0, ShortLink::query()->count());
    }

    public function test_two_places_never_get_the_same_code(): void
    {
        $publication = $this->ready('Spring')->publication;
        $first = ShortLink::to($publication);
        $tries = 0;
        // The first code drawn is one that is taken.
        ShortLink::creating(static function (ShortLink $link) use ($first, &$tries): void {
            if ($tries++ === 0) {
                $link->code = $first->code;
            }
        });
        try {
            self::assertNotSame($first->code, ShortLink::to($publication, page: 2)->code);
            self::assertSame(2, $tries);
        } finally {
            ShortLink::flushEventListeners();
        }
    }

    public function test_the_page_for_publishers_holds_what_to_send(): void
    {
        $publication = $this->ready('Spring')->publication;
        $publication->articles()->create(['title' => 'A <b> & "c"', 'author' => 'Mona', 'excerpt' => 'Slowly.', 'first_page' => 2]);
        $page = $this->actingAs(new GenericUser(['id' => 'amal']))->get("/flipbook/publications/{$publication->id}/share")->assertOk()->assertDontSee('not open to everybody');
        $page->assertSee("A <b> & \"c\"\nMona\nSlowly.\nhttp://localhost/s/");
        self::assertSame(2, substr_count((string) $page->getContent(), 'class="kit"'));
        $publication->fresh()->forceFill(['state' => 'draft'])->save();
        $this->get("/flipbook/publications/{$publication->id}/share")->assertSee('not open to everybody');
        self::assertSame(2, ShortLink::query()->count());
    }

    public function test_what_readers_are_offered_can_be_chosen(): void
    {
        $this->ready('Spring');
        $options = fn (): array => json_decode(html_entity_decode((string) preg_replace('~.*<main data-flipbook="([^"]+)".*~s', '$1', (string) $this->get('/read/spring')->getContent())), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('http://localhost/read/spring', $options()['share']['url']);
        self::assertArrayNotHasKey('networks', $options()['share']);
        config(['flipbook.reader.networks' => ['email']]);
        self::assertSame(['email'], $options()['share']['networks']);
        config(['flipbook.reader.share' => false]);
        self::assertFalse($options()['share']);
        self::assertSame('s/{code}', Route::getRoutes()->getByName('flipbook.short')->uri());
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
