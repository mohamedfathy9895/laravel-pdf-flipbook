<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Http\Access;
use FlipbookKit\Limits\PdfRejected;
use FlipbookKit\Models\Article;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Version;
use FlipbookKit\Models\VersionStatus;
use FlipbookKit\Processing\BrowserSupplied;
use FlipbookKit\Tests\Support\PdfBuilder;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/** A new PDF for a publication, and the way back. */
final class ReplacementTest extends ProcessingTestCase
{
    private const TEXTS = [
        'letter' => 'Dear readers welcome to this issue about water and wind',
        'nile' => 'Along the Nile we travelled for nine days in a small boat',
        'chess' => 'The old master moved his knight and smiled at the crowd',
        'advert' => 'Buy two umbrellas today and pay for only one of them',
    ];

    private Publication $publication;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::define(Access::PUBLISH, static fn (GenericUser $user, ?Publication $publication = null): bool => $user->id === 'amal');
        $this->publishAssets();
        $this->publication = Publication::create(['title' => 'Spring', 'state' => 'published']);
    }

    public function test_articles_that_moved_get_a_suggestion_which_the_publisher_confirms(): void
    {
        $old = $this->version(1, 'letter', 'nile', 'chess');
        [$letter, $nile, $chess] = [$this->article('Letter', 1), $this->article('Nile', 2), $this->article('Chess', 3)];
        self::assertSame([], $this->open());

        $new = $this->version(2, 'letter', 'advert', 'nile');
        self::assertSame($new->id, $this->publication->fresh()->current_version_id);
        // The letter is where it was, so nobody is asked about it.
        self::assertSame([$nile->id => 3, $chess->id => null], $this->open());
        self::assertSame([$new->id, $old->id], [$letter->fresh()->version_id, $nile->fresh()->version_id]);
        // Until then the link opens the page it had.
        self::assertSame(2, $nile->fresh()->first_page);
        $this->amal()->get('/flipbook')->assertSee('Some articles may be on another page now.')->assertSee("/flipbook/publications/{$this->publication->id}/articles");

        $this->patchJson("/flipbook/articles/{$nile->id}", ['title' => 'The Nile'])->assertOk();
        self::assertCount(2, $this->open(), 'another title settles nothing');
        $this->patchJson("/flipbook/articles/{$nile->id}", ['first_page' => 3, 'last_page' => 3])->assertOk();
        $this->patchJson("/flipbook/articles/{$chess->id}", ['confirmed' => true])->assertOk();
        self::assertSame([], $this->open());
        $this->get('/flipbook')->assertDontSee('may be on another page');

        // Back, and forth again: every article knows its page in both.
        $this->postJson("/flipbook/versions/{$old->id}/online")->assertOk();
        self::assertSame([$old->id, 2, 3, []], [$this->publication->fresh()->current_version_id, $nile->fresh()->first_page, $chess->fresh()->first_page, $this->open()]);
        $this->postJson("/flipbook/versions/{$new->id}/online")->assertOk();
        self::assertSame([3, []], [$nile->fresh()->first_page, $this->open()]);
    }

    public function test_the_old_pdf_stays_until_the_new_one_is_ready_and_when_it_fails(): void
    {
        $old = $this->version(1, 'letter');
        file_put_contents($damaged = $this->file(), 'not a PDF');
        $new = $this->upload($damaged, 'books', $this->publication, 2);
        $source = "/flipbook/versions/{$old->id}/source";
        $this->get($source)->assertOk();
        $this->process($new);
        self::assertSame(VersionStatus::Failed, $new->fresh()->status);
        $this->get($source)->assertOk();
        self::assertSame($old->id, $this->publication->fresh()->current_version_id);
        $this->amal()->postJson("/flipbook/versions/{$new->id}/online")->assertStatus(409);
    }

    public function test_whoever_has_the_old_pdf_open_is_told_so(): void
    {
        $old = $this->version(1, 'letter');
        $this->version(2, 'nile');
        foreach (['source', 'files/document.pdf', 'pages/1/text'] as $address) {
            $this->get("/flipbook/versions/{$old->id}/$address")->assertStatus(410);
        }
        $this->publication->fresh()->update(['state' => 'draft']);
        $this->get("/flipbook/versions/{$old->id}/source")->assertNotFound();
    }

    public function test_an_old_pdf_can_be_deleted_but_not_the_one_online(): void
    {
        $old = $this->version(1, 'letter', 'nile');
        $article = $this->article('Nile', 2);
        $new = $this->version(2, 'nile');
        $this->amal()->deleteJson("/flipbook/versions/{$new->id}")->assertStatus(409);
        $this->deleteJson("/flipbook/versions/{$old->id}")->assertOk();
        self::assertSame([], Storage::disk('books')->allFiles("flipbook/{$this->publication->id}/1"));
        // There is nothing left to compare it with.
        self::assertSame([$article->id => null], $this->open());
        $this->get("/flipbook/publications/{$this->publication->id}/pdf")->assertOk()->assertSee('PDF number 2')->assertDontSee('PDF number 1')->assertDontSee('flipbook::');
    }

    public function test_when_the_browser_finds_too_many_pages_the_old_pdf_comes_back(): void
    {
        config(['flipbook.limits.max_pages' => 3]);
        $old = $this->version(1, 'letter', 'nile');
        $article = $this->article('Nile', 2);
        $this->withoutPrograms();
        $new = $this->version(2, 'letter', 'nile', 'chess', 'advert');
        self::assertSame($new->id, $this->publication->fresh()->current_version_id);
        try {
            app(BrowserSupplied::class)->pageCount($new->fresh(), 4);
            self::fail('Too many pages were accepted.');
        } catch (PdfRejected) {
        }
        self::assertSame([$old->id, $old->id, 2], [$this->publication->fresh()->current_version_id, $article->fresh()->version_id, $article->fresh()->first_page]);
    }

    public function test_the_form_for_a_new_pdf_asks_for_nothing_else(): void
    {
        $this->version(1, 'letter');
        $page = $this->amal()->get("/flipbook/new?publication={$this->publication->id}")->assertOk()->assertSee('A new PDF for: Spring')->assertDontSee('name="title"', false);
        self::assertStringContainsString('&quot;publication&quot;:'.$this->publication->id, (string) $page->getContent());
        $this->get('/flipbook/new?publication=999')->assertNotFound();
        $this->actingAs(new GenericUser(['id' => 'reader']))->get("/flipbook/new?publication={$this->publication->id}")->assertNotFound();
    }

    /** @return array<int, int|null> */
    private function open(): array
    {
        $list = $this->amal()->getJson("/flipbook/publications/{$this->publication->id}/articles.json")->assertOk()->json('articles');

        return array_column(array_filter($list, static fn (array $article): bool => $article['moved'] ?? false), 'suggested_page', 'id');
    }

    private function article(string $title, int $page): Article
    {
        return $this->publication->fresh()->articles()->create(['title' => $title, 'first_page' => $page])->refresh();
    }

    private function version(int $number, string ...$pages): Version
    {
        $pdf = new PdfBuilder;
        foreach ($pages as $page) {
            $pdf->page([[50, 700, self::TEXTS[$page]]]);
        }
        $this->process($version = $this->upload($pdf->save($this->file()), 'books', $this->publication, $number));

        return $version->refresh();
    }

    private function amal(): self
    {
        return $this->actingAs(new GenericUser(['id' => 'amal']));
    }
}
