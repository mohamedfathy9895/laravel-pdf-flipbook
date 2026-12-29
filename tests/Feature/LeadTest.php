<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Events\LeadCaptured;
use FlipbookKit\Extraction\PopplerExtractor;
use FlipbookKit\Http\Access;
use FlipbookKit\Http\Passes;
use FlipbookKit\Leads\Deliveries;
use FlipbookKit\Leads\Destinations\Webhook;
use FlipbookKit\Leads\PublicAddress;
use FlipbookKit\Models\Delivery;
use FlipbookKit\Models\Lead;
use FlipbookKit\Models\LeadForm;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Version;
use FlipbookKit\Models\Visit;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;

/** Forms for readers: what they keep closed, and where the answers go. */
final class LeadTest extends ProcessingTestCase
{
    /** One on each page. None is part of another. */
    private const WORDS = ['alphaone', 'bravotwo', 'charliethree', 'deltafour', 'echofive'];

    protected function setUp(): void
    {
        parent::setUp();
        Gate::define(Access::PUBLISH, static fn (GenericUser $user, ?Publication $publication = null): bool => $user->id === 'amal');
        $this->publishAssets();
        config(['mail.default' => 'array', 'mail.from' => ['address' => 'site@example.com', 'name' => 'Site']]);
        $this->app->bind(PublicAddress::class, static fn () => new PublicAddress(false, static fn (string $host): array => ['hooks.example' => ['93.184.215.14'], 'inside.example' => ['10.0.0.5']][$host] ?? []));
    }

    /** @return iterable<string, array{string}> the disk that keeps the files: one without links, and a local one */
    public static function disks(): iterable
    {
        yield 'local' => ['books'];
        yield 'remote' => ['remote'];
    }

    #[DataProvider('disks')]
    public function test_nothing_of_the_other_pages_leaves_the_server(string $disk): void
    {
        [$version, $quote] = $this->processed($disk);
        $form = $this->form($version, ['free_pages' => 2]);
        // Until the PDF with the free pages is there, all pages are closed.
        self::assertSame(range(1, 5), $this->closed($version, $quote));
        self::assertNull($this->given($version)['source']);
        $this->artisan('flipbook:tend')->expectsOutputToContain('PDFs with free pages made: 1.')->assertSuccessful();
        $this->artisan('flipbook:tend')->expectsOutputToContain('PDFs with free pages made: 0.')->assertSuccessful();
        self::assertSame([3, 4, 5], $this->closed($version, $quote));
        $options = $this->given($version);
        self::assertSame([true, 2, false], [$options['form']['closed'], $options['form']['page'], $options['download']]);

        // The form opens everything, for this reader only.
        $sent = $this->fill($version)->assertOk();
        $pass = $sent->json('pass');
        self::assertSame([], $this->closed($version, $quote, $pass));
        self::assertSame([3, 4, 5], $this->closed($version, $quote));
        self::assertArrayNotHasKey('form', $this->given($version, $pass));
        $cookie = $sent->getCookie("flipbook_pass_{$version->publication_id}");
        self::assertSame($pass, $cookie?->getValue());
        self::assertTrue($cookie->isHttpOnly());

        // Another number of pages, and another PDF.
        $form->update(['free_pages' => 4]);
        self::assertSame(range(1, 5), $this->closed($version, $quote));
        $before = $version->fresh()->preview_path;
        $this->artisan('flipbook:tend');
        self::assertSame([5], $this->closed($version, $quote));
        self::assertFalse(Storage::disk($disk)->exists($before));
        $form->update(['active' => false]);
        self::assertSame([], $this->closed($version, $quote));
    }

    public function test_a_pass_belongs_to_one_publication_and_runs_out(): void
    {
        $version = $this->ready();
        $other = $this->ready('Other');
        foreach ([$version, $other] as $one) {
            $this->form($one, ['place' => 'open']);
        }
        $pass = $this->fill($version)->json('pass');
        $source = "/flipbook/versions/{$version->id}/source";
        $this->get($source)->assertForbidden()->assertExactJson(['error' => 'form']);
        $this->get("$source?pass=$pass")->assertOk()->assertJsonPath('url', "http://localhost/flipbook/versions/{$version->id}/files/document.pdf?pass=$pass");
        $this->get($source, [Passes::HEADER => $pass])->assertOk();
        $this->withCookie("flipbook_pass_{$version->publication_id}", $pass)->get($source)->assertOk()->assertJsonPath('url', "http://localhost/flipbook/versions/{$version->id}/files/document.pdf");
        $this->withCookie("flipbook_pass_{$other->publication_id}", $pass)->get("/flipbook/versions/{$other->id}/source")->assertForbidden();
        $this->defaultCookies = [];
        $this->get("/flipbook/versions/{$other->id}/source?pass=$pass")->assertForbidden();
        [$lead, $until, $sign] = explode('.', $pass);
        foreach ([($lead + 1).".$until.$sign", "$lead.".($until + 1).".$sign", "$lead.$until.".str_repeat('0', 64), '', 'x'] as $wrong) {
            $this->get("$source?pass=".rawurlencode($wrong))->assertForbidden();
        }
        $this->get("$source?pass[]=$pass")->assertForbidden();
        $this->travel(Passes::DAYS)->days();
        $this->get("$source?pass=$pass")->assertForbidden();
    }

    /** @param array<string, mixed> $form */
    #[TestWith([['required' => false]])]
    #[TestWith([['place' => 'download']])]
    #[TestWith([['active' => false]])]
    #[TestWith([['free_pages' => 10]])]
    public function test_other_forms_close_nothing(array $form): void
    {
        $version = $this->ready();
        $this->form($version, $form);
        $this->get("/flipbook/versions/{$version->id}/source")->assertOk();
        self::assertStringContainsString('document.pdf', (string) $this->given($version)['download']);
        self::assertSame($form['active'] ?? true, isset($this->given($version)['form']));
    }

    public function test_publishers_read_without_the_form(): void
    {
        $version = $this->ready();
        $this->form($version, ['place' => 'open']);
        $this->actingAs(new GenericUser(['id' => 'amal']));
        $this->get("/flipbook/versions/{$version->id}/source")->assertOk();
        self::assertArrayNotHasKey('form', $this->given($version));
    }

    public function test_pages_behind_a_form_are_kept_by_nobody_on_the_way(): void
    {
        $version = $this->ready();
        self::assertStringNotContainsString('no-store', (string) $this->get('/read/spring')->headers->get('Cache-Control'));
        $this->form($version, ['place' => 'open']);
        $page = $this->get('/read/spring')->assertOk()->assertSee('"isAccessibleForFree":"False"', false);
        self::assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        self::assertNull($page->headers->get('X-Robots-Tag'));
        self::assertStringContainsString('no-store', (string) $this->fill($version)->headers->get('Cache-Control'));
    }

    public function test_without_ghostscript_the_form_comes_first(): void
    {
        $this->withoutPrograms();
        $version = $this->ready();
        $this->form($version, ['free_pages' => 2]);
        $this->artisan('flipbook:tend')->expectsOutputToContain('PDFs with free pages made: 0.')->assertSuccessful();
        $this->get("/flipbook/versions/{$version->id}/source")->assertForbidden();
        $this->actingAs(new GenericUser(['id' => 'amal']))->get("/flipbook/publications/{$version->publication_id}/leads")->assertSee('This server has no Ghostscript');
    }

    public function test_a_pdf_that_cannot_be_cut_is_not_tried_for_ever(): void
    {
        // Not a PDF at all.
        $version = $this->ready();
        $this->form($version, ['free_pages' => 2]);
        for ($i = 0; $i < 5; $i++) {
            $this->artisan('flipbook:tend')->assertSuccessful();
        }
        self::assertSame([3, null], [$version->fresh()->preview_tries, $version->fresh()->preview_path]);
        $this->assertNoWorkFoldersLeft();
    }

    public function test_pictures_of_closed_pages_are_not_shown(): void
    {
        $version = $this->ready();
        $article = $version->publication->articles()->create(['title' => 'Nile', 'first_page' => 4]);
        Storage::disk('books')->put('nile.jpg', 'picture');
        $article->forceFill(['image_disk' => 'books', 'image_path' => 'nile.jpg', 'image_page' => 4])->save();
        $address = "/flipbook/articles/{$article->id}/image.jpg";
        $this->get($address)->assertOk();
        $form = $this->form($version, ['free_pages' => 3]);
        $this->get($address)->assertNotFound();
        self::assertStringNotContainsString('image.jpg', Blade::render('<x-flipbook-highlights publication="spring" />'));
        $this->get('/read/spring/nile')->assertDontSee("articles/{$article->id}/", false);
        $form->update(['free_pages' => 4]);
        $this->get($address)->assertOk();
        // One that the publisher chose is meant to be seen.
        $form->update(['place' => 'open']);
        $article->fresh()->forceFill(['image_page' => null])->save();
        $this->get($address)->assertOk();
    }

    public function test_an_answer_is_saved_with_the_texts_that_were_shown(): void
    {
        Event::fake([LeadCaptured::class]);
        $version = $this->ready();
        $form = $this->form($version, ['ask' => ['name' => 'required', 'company' => 'optional', 'phone' => 'off'], 'question' => 'Why?', 'consent' => 'Send me news', 'tracking' => true]);
        $article = $version->publication->articles()->create(['title' => 'Nile', 'first_page' => 4]);
        $this->fill($version, ['name' => 'منى', 'phone' => '123', 'answer' => 'Because', 'consent' => true, 'tracking' => true, 'page' => 2, 'article' => $article->id])->assertOk();
        $form->update(['consent' => 'Something else', 'question' => 'Who?']);
        $lead = Lead::query()->sole();
        self::assertSame(['email' => 'mona@example.com', 'name' => 'منى', 'company' => null, 'phone' => null, 'question' => 'Why?', 'answer' => 'Because', 'consent' => 'Send me news', 'page' => 2, 'article_id' => $article->id, 'language' => 'en'],
            $lead->only(['email', 'name', 'company', 'phone', 'question', 'answer', 'consent', 'page', 'article_id', 'language']));
        self::assertStringContainsString('which pages I read', (string) $lead->tracking);
        Event::assertDispatched(LeadCaptured::class, static fn (LeadCaptured $event): bool => $event->lead->is($lead));
        $this->fill($version, ['name' => 'Omar', 'consent' => false]);
        self::assertSame([null, null], array_values(Lead::query()->latest('id')->first()->only(['consent', 'tracking'])));
    }

    public function test_wrong_answers_are_refused(): void
    {
        $version = $this->ready();
        $this->fill($version)->assertNotFound();
        $this->form($version, ['ask' => ['name' => 'required'], 'consent' => 'Agreed', 'consent_required' => true]);
        $right = ['name' => 'Mona', 'consent' => true];
        foreach ([['email' => 'x'], ['email' => ''], ['email' => ['a@example.com']], ['name' => ''], ['consent' => false], ['name' => str_repeat('x', 256)], ['more_about_you' => 'http://spam.example']] as $wrong) {
            $this->app->make('cache')->flush();
            $this->fill($version, $wrong + $right)->assertUnprocessable()->assertJsonValidationErrors(array_keys($wrong));
        }
        self::assertSame(0, Lead::query()->count());
        $this->app->make('cache')->flush();
        for ($i = 0; $i < 10; $i++) {
            $this->fill($version, $right)->assertOk();
        }
        $this->fill($version, $right)->assertTooManyRequests();
    }

    public function test_answers_are_sent_by_email_and_to_a_webhook(): void
    {
        Http::fake(['https://hooks.example/*' => Http::response('ok')]);
        $version = $this->ready();
        $form = $this->form($version, ['mail_to' => 'editor@example.com', 'webhook_url' => 'https://hooks.example/in?x=1', 'webhook_secret' => 'secret', 'consent' => 'News']);
        $this->fill($version, ['name' => "Mona\r\nBcc: all@example.com", 'consent' => true])->assertOk();
        Http::assertNothingSent();
        $this->artisan('flipbook:tend')->expectsOutputToContain('Leads sent on: 2.')->assertSuccessful();
        $this->artisan('flipbook:tend')->expectsOutputToContain('Leads sent on: 0.')->assertSuccessful();

        $mail = $this->app->make('mailer')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        self::assertSame(['editor@example.com', 'mona@example.com', 'New reader: Spring'], [$mail->getTo()[0]->getAddress(), $mail->getReplyTo()[0]->getAddress(), $mail->getSubject()]);
        self::assertStringContainsString('Consent: News', $mail->getTextBody());
        self::assertSame([], $mail->getBcc());

        Http::assertSentCount(1);
        Http::assertSent(function (SentRequest $request): bool {
            preg_match('~^t=(\d+),v1=([0-9a-f]{64})$~', $request->header('X-Flipbook-Signature')[0], $m);

            return $request->url() === 'https://hooks.example/in?x=1' && Webhook::sign($request->body(), (int) $m[1], 'secret') === $m[2]
                && $request['lead']['email'] === 'mona@example.com' && $request['publication']['title'] === 'Spring' && $request['type'] === 'lead.captured';
        });
        self::assertSame(2, Delivery::query()->whereNotNull('done_at')->count());
    }

    public function test_what_does_not_arrive_is_tried_again_and_given_up_in_the_end(): void
    {
        $this->travelTo('2027-03-10T10:00:00Z');
        Http::fake(['*' => Http::sequence()->pushStatus(500)->pushStatus(302)->whenEmpty(Http::response('no', 503))]);
        $version = $this->ready();
        $this->form($version, ['webhook_url' => 'https://hooks.example/in', 'webhook_secret' => 'secret']);
        $this->fill($version);
        $run = fn (): int => $this->app->make(Deliveries::class)->run();
        foreach (Deliveries::PAUSES as $i => $pause) {
            $run();
            self::assertSame($i + 1, Delivery::query()->sole()->tries);
            $this->travel($pause - 1)->seconds();
            $run();
            self::assertSame($i + 1, Delivery::query()->sole()->tries);
            $this->travel(1)->seconds();
        }
        $run();
        self::assertSame([null, 'The address answered with 503.'], [Delivery::query()->sole()->next_at, Delivery::query()->sole()->error]);
        $this->travel(30)->days();
        self::assertSame(0, $run());

        $this->actingAs(new GenericUser(['id' => 'amal']));
        $address = "/flipbook/publications/{$version->publication_id}/leads";
        $this->get($address)->assertSee('could not be sent on: 1.')->assertSee('answered with 503');
        $this->post("$address/retry")->assertStatus(303);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake();
        self::assertSame(1, $run());
        $this->get($address)->assertDontSee('could not be sent on')->assertDontSee('still to be sent');
    }

    public function test_the_same_answer_is_not_sent_by_two_runs(): void
    {
        $version = $this->ready();
        $this->form($version, ['webhook_url' => 'https://hooks.example/in', 'webhook_secret' => 'secret']);
        $this->fill($version);
        $count = 0;
        Http::fake(function () use (&$count) {
            $count++;
            // Another run begins while this one waits for the answer.
            $this->app->make(Deliveries::class)->run();

            return Http::response('ok');
        });
        $this->app->make(Deliveries::class)->run();
        self::assertSame(1, $count);
    }

    #[TestWith(['http://127.0.0.1/', false])]
    #[TestWith(['http://10.1.2.3/', false])]
    #[TestWith(['http://169.254.169.254/latest/meta-data', false])]
    #[TestWith(['http://100.64.0.1/', false])]
    #[TestWith(['http://0.0.0.0/', false])]
    #[TestWith(['http://224.0.0.1/', false])]
    #[TestWith(['http://[::1]/', false])]
    #[TestWith(['http://[::ffff:127.0.0.1]/', false])]
    #[TestWith(['http://[::ffff:7f00:1]/', false])]
    #[TestWith(['http://[64:ff9b::a00:1]/', false])]
    #[TestWith(['http://[2002:7f00:1::]/', false])]
    #[TestWith(['http://[fd00::1]/', false])]
    #[TestWith(['http://[fe80::1]/', false])]
    #[TestWith(['http://inside.example/', false])]
    #[TestWith(['http://unknown.example/', false])]
    #[TestWith(['http://2130706433/', false])]
    #[TestWith(['ftp://hooks.example/', false])]
    #[TestWith(['file:///etc/passwd', false])]
    #[TestWith(['https://user:pass@hooks.example/', false])]
    #[TestWith(['https://hooks.example:8443/in', true])]
    #[TestWith(['http://93.184.215.14/', true])]
    #[TestWith(['http://[2606:2800:21f:cb07:6820:80da:af6b:8b2c]/', true])]
    public function test_webhooks_lead_only_to_the_internet(string $url, bool $public): void
    {
        if (! $public) {
            $this->expectException(RuntimeException::class);
        }
        self::assertNotEmpty($this->app->make(PublicAddress::class)->pinned($url)[CURLOPT_RESOLVE]);
    }

    public function test_a_webhook_goes_to_the_address_that_was_checked(): void
    {
        self::assertSame(['hooks.example:8443:93.184.215.14'], $this->app->make(PublicAddress::class)->pinned('https://hooks.example:8443/in')[CURLOPT_RESOLVE]);
        self::assertSame(['localhost:80:127.0.0.1'], (new PublicAddress(true, static fn (): array => ['127.0.0.1']))->pinned('http://localhost/')[CURLOPT_RESOLVE]);
    }

    public function test_the_publisher_sets_up_the_form_and_gets_the_answers(): void
    {
        $version = $this->ready();
        $this->actingAs(new GenericUser(['id' => 'amal']));
        $page = "/flipbook/publications/{$version->publication_id}";
        $right = ['active' => 1, 'place' => 'page', 'free_pages' => 4, 'required' => 1, 'title' => 'More <b>', 'ask' => ['name' => 'required', 'company' => 'off', 'phone' => 'off'], 'webhook_url' => 'https://hooks.example/in'];
        $this->post("$page/form", $right)->assertStatus(303);
        $form = LeadForm::query()->sole();
        self::assertSame([true, 4, true, false, false, 48], [$form->active, $form->free_pages, $form->required, $form->tracking, $form->consent_required, strlen((string) $form->webhook_secret)]);
        $this->get("$page/leads")->assertOk()->assertSee('More &lt;b&gt;', false)->assertSee($form->webhook_secret)->assertSee('is being made')->assertSee('Nobody has sent');
        foreach ([['place' => 'x'], ['free_pages' => 0], ['free_pages' => null], ['ask' => ['age' => 'off']], ['consent_required' => 1], ['privacy_url' => 'javascript:alert(1)'], ['mail_to' => 'x'], ['webhook_url' => 'http://inside.example/'], ['webhook_url' => 'http://127.0.0.1']] as $wrong) {
            $this->from("$page/leads")->post("$page/form", $wrong + $right)->assertRedirect("$page/leads")->assertSessionHasErrors();
        }
        $this->followingRedirects()->from("$page/leads")->post("$page/form", ['mail_to' => 'x', 'title' => 'Typed'] + $right)->assertSee('aria-invalid=true', false)->assertSee('Typed');
        self::assertSame('More <b>', $form->fresh()->title);

        $this->app->make('auth')->forgetGuards();
        $this->fill($version, ['name' => '=1+1'])->assertOk();
        $this->fill($version, ['name' => 'Omar', 'email' => 'omar@example.com'])->assertOk();
        $this->actingAs(new GenericUser(['id' => 'amal']));
        $this->get("$page/leads")->assertSee('mona@example.com')->assertSee('omar@example.com')->assertSee('Answers: 2');
        $csv = $this->get("$page/leads.csv")->assertOk()->streamedContent();
        self::assertStringContainsString(",mona@example.com,'=1+1,", $csv);
        $lead = Lead::query()->where('email', 'mona@example.com')->sole();
        $this->post("/flipbook/leads/{$lead->id}/delete")->assertStatus(303);
        $this->post("/flipbook/leads/{$lead->id}/delete")->assertNotFound();
        self::assertSame(['omar@example.com'], Lead::query()->pluck('email')->all());
        self::assertSame(1, Delivery::query()->count());
    }

    public function test_only_readers_who_agreed_are_named_in_the_statistics(): void
    {
        $version = $this->ready();
        $this->form($version, ['place' => 'open', 'tracking' => true]);
        $visit = fn (string $name, string $pass) => $this->postJson("/flipbook/versions/{$version->id}/visits?pass=$pass", ['visit' => str_repeat($name, 32), 'pages' => [1 => 3], 'last' => 1, 'seconds' => 3, 'actions' => []])->assertOk();
        $visit('a', $this->fill($version, ['name' => 'Mona', 'tracking' => true])->json('pass'));
        $visit('b', $this->fill($version, ['name' => 'Omar', 'email' => 'omar@example.com'])->json('pass'));
        self::assertSame(['Mona (mona@example.com)', null], Visit::query()->orderBy('id')->pluck('person_name')->all());
        Lead::query()->where('email', 'mona@example.com')->sole()->delete();
        self::assertSame([null, null], Visit::query()->orderBy('id')->pluck('person')->all());
    }

    /**
     * Asks every address for readers, for every page.
     *
     * @return list<int> pages of which nothing was found, when all addresses agree
     */
    private function closed(Version $version, string $quote, ?string $pass = null): array
    {
        $version = $version->fresh();
        $about = "/flipbook/versions/{$version->id}";
        $more = $pass === null ? '' : "?pass=$pass";
        $get = fn (string $address): TestResponse => $this->get($address.($pass === null ? '' : (str_contains($address, '?') ? '&' : '?')."pass=$pass"));
        $pdf = function (string $address) use ($get): string {
            $answer = $get($address);
            if (! $answer->isOk()) {
                return '';
            }
            file_put_contents($file = $this->file(), $answer->baseResponse instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse ? $answer->baseResponse->getFile()->getContent() : $answer->streamedContent());

            return implode(' ', array_map(static fn ($page): string => $page->text(), iterator_to_array($this->app->make(PopplerExtractor::class)->pages($file), false)));
        };
        $source = $get("$about/source");
        $texts = ['source' => $source->isOk() ? $pdf(str_replace('http://localhost', '', strtok((string) $source->json('url'), '?'))) : ''];
        if ($source->isOk()) {
            self::assertCount(preg_match_all('~\w+~', $texts['source']), $source->json('pages'));
        }
        $all = $pdf("$about/files/document.pdf").$pdf("$about/files/original.pdf").$get("$about/files/document.pdf?download=1")->getStatusCode();
        // The whole PDF only to those who may see all of it.
        self::assertSame($pass === null && $version->publication->leadForm?->freePages() !== null ? 403 : 200, (int) substr($all, -3));
        foreach (['text', 'words', 'reading'] as $kind) {
            $texts[$kind] = implode(' ', array_map(static fn (int $page): string => (string) $get("$about/pages/$page/$kind")->getContent(), range(1, 5)));
        }
        $texts['search'] = implode(' ', array_map(static fn (string $word): string => (string) $get("$about/search?q=$word")->getContent(), self::WORDS));
        $texts['quotes'] = implode(' ', array_map(fn (int $page): string => (string) $this->postJson("/flipbook/publications/{$version->publication_id}/quotes$more", ['version' => $version->id, 'page' => $page, 'first' => 0, 'last' => 0])->getContent(), range(1, 5)));
        $texts['videos'] = implode(' ', $version->hotspots()->get()->map(static fn ($video): string => $get("/flipbook/videos/{$video->id}/file")->isOk() ? self::WORDS[$video->page - 1] : '')->all());
        $closed = array_map(static fn (string $text): array => array_values(array_filter(range(1, 5), static fn (int $page): bool => ! str_contains($text, self::WORDS[$page - 1]))), $texts);
        foreach ($closed as $kind => $pages) {
            self::assertSame($closed['source'], $pages, $kind);
        }
        // The page itself, also with a quote from the last page.
        foreach (['/read/spring', '/read/spring/last', '/read/spring?page=5', $quote] as $address) {
            $page = (string) $get($address)->assertOk()->getContent();
            foreach ($closed['source'] as $number) {
                self::assertStringNotContainsString(self::WORDS[$number - 1], $page, $address);
            }
        }

        return $closed['source'];
    }

    /** @return array{Version, string} a PDF with five pages that went through everything, and the address of a quote from the last */
    private function processed(string $disk): array
    {
        config(['flipbook.storage.disk' => $disk]);
        $version = $this->upload($this->pdf(self::WORDS), $disk, Publication::create(['title' => 'Spring', 'state' => 'published']));
        $this->process($version);
        $version->refresh();
        self::assertSame('ready', $version->status->value, (string) $version->error_log);
        $publication = $version->publication;
        $publication->articles()->create(['title' => 'Last', 'first_page' => 1, 'last_page' => 5]);
        foreach (range(1, 5) as $page) {
            Storage::disk($disk)->put("$page.mp4", self::WORDS[$page - 1]);
            $version->hotspots()->create(['page' => $page, 'x' => 0, 'y' => 0, 'width' => 1, 'height' => 1, 'title' => "Video $page", 'provider' => 'file'])
                ->forceFill(['video' => "$page.mp4", 'disk' => $disk])->save();
        }
        $quote = $this->postJson("/flipbook/publications/{$publication->id}/quotes", ['version' => $version->id, 'page' => 5, 'first' => 0, 'last' => 0])->assertOk()->json('url');

        return [$version, str_replace('http://localhost', '', $quote)];
    }

    /** @param array<string, mixed> $more */
    private function form(Version $version, array $more = []): LeadForm
    {
        return LeadForm::query()->create($more + ['publication_id' => $version->publication_id, 'active' => true, 'place' => 'page', 'free_pages' => 3, 'required' => true]);
    }

    /** @param array<string, mixed> $more */
    private function fill(Version $version, array $more = []): TestResponse
    {
        return $this->postJson("/flipbook/publications/{$version->publication_id}/leads", $more + ['email' => 'mona@example.com']);
    }

    /** @return array<string, mixed> what the viewer gets */
    private function given(Version $version, ?string $pass = null): array
    {
        $page = (string) $this->get($version->publication->url().($pass === null ? '' : "?pass=$pass"))->assertOk()->getContent();

        return json_decode(html_entity_decode((string) preg_replace('~.*<main data-flipbook="([^"]+)".*~s', '$1', $page)), true, flags: JSON_THROW_ON_ERROR);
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
