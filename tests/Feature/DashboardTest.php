<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Http\Access;
use FlipbookKit\Http\DashboardController;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Version;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;

/** The pages for publishers. "amal" may change everything, "omar" only what has his name in the title. */
final class DashboardTest extends ProcessingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Gate::define(Access::PUBLISH, static fn (GenericUser $user, ?Publication $publication = null): bool => $user->id === 'amal'
            || ($user->id === 'omar' && str_contains((string) $publication?->title, 'Omar')));
        $this->publishAssets();
    }

    public function test_people_without_the_right_see_nothing(): void
    {
        Route::get('login', static fn (): string => 'Sign in')->name('login');
        $id = Publication::create(['title' => 'Secret plans'])->id;
        foreach (['/flipbook', '/flipbook/new', "/flipbook/publications/$id/edit"] as $address) {
            $this->get($address)->assertRedirect('/login');
        }
        foreach (['/flipbook' => 403, '/flipbook?before=1' => 403, '/flipbook/new' => 403, "/flipbook/publications/$id/edit" => 404] as $address => $status) {
            $this->see($address, 'reader')->assertStatus($status)->assertDontSee('Secret plans');
        }
        $this->see('/flipbook/publications/999/edit')->assertNotFound();
        $this->see('/flipbook')->assertOk()->assertSee('Secret plans')->assertSee('noindex', false);
    }

    public function test_the_gate_is_asked_about_each_publication(): void
    {
        $mine = $this->ready('Omar & sons');
        $other = $this->ready('Other');
        $this->see('/flipbook', 'omar')->assertOk()->assertSee('Omar &amp; sons', false)->assertDontSee('Other')->assertDontSee('Upload a PDF');
        $this->see("/flipbook/publications/{$mine->publication_id}/edit", 'omar')->assertOk();
        $this->see("/flipbook/publications/{$other->publication_id}/edit", 'omar')->assertNotFound();
        // He can finish the work on his own PDF, but not begin a new one.
        $this->see("/flipbook/new?version={$mine->id}", 'omar')->assertOk();
        $this->see("/flipbook/new?version={$other->id}", 'omar')->assertForbidden();
        $this->see('/flipbook/new', 'omar')->assertForbidden();
    }

    public function test_the_list_shows_state_date_and_password(): void
    {
        $this->travelTo('2027-03-01T05:00:00Z');
        config(['app.timezone' => 'Africa/Cairo']);
        Publication::create(['title' => 'One']);
        $this->see('/flipbook')->assertSee('Draft')->assertDontSee('<time', false)->assertDontSee('With a password')->assertDontSee('/read/one');

        $version = $this->ready('Two');
        $version->publication->publish(now()->addDay())->protectWith('open sesame')->save();
        $page = $this->see('/flipbook')->assertSee('Scheduled')->assertSee('With a password')->assertSee('http://localhost/read/two')
            ->assertSee('datetime="2027-03-02T05:00:00Z">2027-03-02 07:00 EET<', false)->assertDontSee('class="work"', false);
        self::assertStringNotContainsString('$2y$', (string) $page->getContent());
        $page->assertSeeInOrder(['Two', 'One']);
        $this->travel(2)->days();
        $this->see('/flipbook')->assertSee('Published')->assertDontSee('Scheduled');
    }

    /** @param array<string, mixed> $state */
    #[TestWith([['status' => 'pending', 'progress' => 0], 'The PDF is being processed: 0%.', 'Follow the progress'])]
    #[TestWith([['status' => 'processing', 'progress' => 40], 'The PDF is being processed: 40%.', 'Follow the progress'])]
    #[TestWith([['status' => 'failed', 'error_code' => 'processing.cover'], 'The cover image could not be made. Try again, or continue without it.', 'See what can be done'])]
    #[TestWith([['status' => 'failed'], 'The PDF could not be processed.', 'See what can be done'])]
    #[TestWith([['status' => 'ready', 'cover_path' => null], 'Some text or the cover is still missing.', 'Finish it now'])]
    #[TestWith([['status' => 'ready', 'text_source' => null], 'Some text or the cover is still missing.', 'Finish it now'])]
    public function test_unfinished_work_is_shown(array $state, string $text, string $action): void
    {
        // The new PDF of a publication whose old one stays online.
        $old = $this->ready('Test');
        $new = $this->ready('Test', $old->publication, 2);
        $old->publication->currentVersion()->associate($old)->save();
        $new->forceFill($state)->save();
        foreach (['/flipbook', "/flipbook/publications/{$old->publication_id}/edit"] as $address) {
            $this->see($address)->assertOk()->assertSee($text)->assertSee($action)
                ->assertSee("http://localhost/flipbook/new?version={$new->id}")->assertSee('/read/test');
        }
        $new->delete();
        $this->see('/flipbook')->assertDontSee($action);
    }

    public function test_a_long_list_comes_in_pages(): void
    {
        $size = DashboardController::PER_PAGE;
        for ($i = 1; $i <= 2 * $size; $i++) {
            // Others are in between, which must not leave gaps.
            Publication::create(['title' => "Omar $i."]);
            Publication::create(['title' => "Other $i."]);
        }
        $seen = [];
        for ($address = '/flipbook', $pages = 0; $address !== null; $pages++) {
            $page = (string) $this->see($address, 'omar')->assertOk()->getContent();
            self::assertSame($pages > 0, str_contains($page, 'Newest'));
            preg_match_all('~(Omar|Other) (\d+)\.</a>~', $page, $m);
            self::assertCount($size, $m[0]);
            array_push($seen, ...$m[2]);
            $address = preg_match('~rel="next" href="([^"]+)"~', $page, $m) ? $m[1] : null;
        }
        self::assertSame(2, $pages);
        self::assertSame(array_map(strval(...), range(2 * $size, 1)), $seen);
        $this->see('/flipbook?before[]=x')->assertOk();
    }

    public function test_the_settings_page_gives_the_script_what_it_needs(): void
    {
        $version = $this->ready('العدد <1>');
        $version->publication->protectWith('open sesame')->save();
        $page = $this->see("/flipbook/publications/{$version->publication_id}/edit")->assertOk()
            ->assertSee('العدد &lt;1&gt;', false)->assertSee('http://localhost/read/العدد-1');
        self::assertDoesNotMatchRegularExpression('~<script(?![^>]*\ssrc=| type="application/ld)|<style|\sstyle=|\son\w+=~', (string) $page->getContent());
        preg_match('~data-flipbook="([^"]*)"~', (string) $page->getContent(), $m);
        $options = json_decode(html_entity_decode($m[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('http://localhost/flipbook', $options['url']);
        self::assertSame(['العدد <1>', 'published', true], [$options['publication']['title'], $options['publication']['state'], $options['publication']['has_password']]);

        $this->app->setLocale('ar');
        $this->see("/flipbook/publications/{$version->publication_id}/edit")->assertSee('dir="rtl"', false)->assertSee('الإعدادات')->assertDontSee('flipbook::');
        $this->see('/flipbook')->assertSee('المنشورات')->assertSee('منشور')->assertDontSee('flipbook::');
    }

    public function test_an_empty_dashboard_leads_to_the_form(): void
    {
        $this->see('/flipbook')->assertOk()->assertSee('no publications yet')->assertSee('http://localhost/flipbook/new');
    }

    private function see(string $address, string $who = 'amal'): TestResponse
    {
        return $this->actingAs(new GenericUser(['id' => $who]))->get($address);
    }

    /** As if it had been processed. */
    private function ready(string $title, ?Publication $publication = null, int $number = 1): Version
    {
        $publication ??= Publication::create(['title' => $title, 'state' => 'published']);
        $version = $this->upload(__FILE__, 'books', $publication, $number);
        $version->forceFill(['status' => 'ready', 'step' => null, 'progress' => 100, 'page_count' => 1, 'text_source' => 'server', 'cover_path' => 'cover.jpg'])->save();
        $publication->currentVersion()->associate($version)->save();

        return $version;
    }
}
