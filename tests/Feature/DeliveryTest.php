<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Http\Access;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Version;
use FlipbookKit\Processing\Processor;
use FlipbookKit\Processing\RunResult;
use FlipbookKit\Processing\WorkFolder;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;

final class DeliveryTest extends ProcessingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Gate::define(Access::PUBLISH, static fn (GenericUser $user, ?Publication $publication = null): bool => $user->id === 'amal');
    }

    /** On a disk with files on this server, and on one without links or local files. */
    #[TestWith(['books'])]
    #[TestWith(['remote'])]
    public function test_readers_get_the_pdf_whole_and_in_ranges(string $disk): void
    {
        $this->process($version = $this->upload(disk: $disk));
        $pdf = (string) Storage::disk($disk)->get($version->original_path);
        $size = strlen($pdf);

        $url = $this->getJson("/flipbook/versions/{$version->id}/source")->assertOk()
            ->assertJson(['bytes' => $size, 'expires_in' => null, 'pages' => [[600, 800], [600, 800], [600, 800]]])->assertHeader('Cache-Control', 'no-store, private')->json('url');
        $whole = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Accept-Ranges', 'bytes')->assertHeader('Content-Length', (string) $size);
        self::assertSame($pdf, $whole->streamedContent());
        $etag = (string) $whole->headers->get('ETag');

        foreach (['bytes=0-9' => [0, 9], 'bytes=100-199' => [100, 199], 'bytes=-20' => [$size - 20, $size - 1], "bytes=$size-" => null,
            'bytes=50-' => [50, $size - 1], 'bytes=10-999999' => [10, $size - 1]] as $range => $expected) {
            $answer = $this->get($url, ['Range' => $range]);
            if ($expected === null) {
                $answer->assertStatus(416)->assertHeader('Content-Range', "bytes */$size");

                continue;
            }
            [$from, $to] = $expected;
            $answer->assertStatus(206)->assertHeader('Content-Range', "bytes $from-$to/$size");
            self::assertSame(substr($pdf, $from, $to - $from + 1), $answer->streamedContent(), $range);
        }
        $this->get($url, ['Range' => 'bytes=0-9', 'If-Range' => $etag])->assertStatus(206);
        $this->get($url, ['Range' => 'bytes=0-9', 'If-Range' => '"old"'])->assertOk();
        $this->get($url, ['If-None-Match' => $etag])->assertStatus(304);

        foreach (['cover.jpg' => $version->cover_path, 'share.jpg' => $version->share_path] as $name => $path) {
            $image = $this->get("/flipbook/versions/{$version->id}/files/$name")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
            self::assertSame(Storage::disk($disk)->get($path), $image->streamedContent());
        }
        foreach (['original.pdf', '..', '%2e%2e%2f.env'] as $name) {
            $this->get("/flipbook/versions/{$version->id}/files/$name")->assertNotFound();
        }
    }

    public function test_the_compressed_copy_is_sent_when_there_is_one(): void
    {
        config(['flipbook.compression.above_megabytes' => 0]);
        $this->process($version = $this->upload(\FlipbookKit\Tests\Support\PhotoPdf::save($this->file()), 'books'));
        $this->get("/flipbook/versions/{$version->id}/files/document.pdf")->assertHeader('Content-Length', (string) $version->web_bytes);
    }

    public function test_only_what_is_online_can_be_read(): void
    {
        $this->process($old = $this->upload(disk: 'books'));
        $new = $this->upload(disk: 'books', publication: $old->publication, number: 2);
        $links = static fn (Version $v): array => ["/flipbook/versions/{$v->id}/source", "/flipbook/versions/{$v->id}/files/document.pdf"];

        foreach ($links($old) as $link) {
            $this->get($link)->assertOk();
        }
        foreach ($links($new) as $link) {
            $this->get($link)->assertNotFound();
        }
        $this->process($new);
        foreach ($links($old) as $link) {
            $this->actingAs(new GenericUser(['id' => 'reader']))->get($link)->assertStatus(410);
            $this->actingAs(new GenericUser(['id' => 'amal']))->get($link)->assertOk();
        }
        $this->get('/flipbook/versions/999999999999999999/source')->assertNotFound();
    }

    public function test_the_publisher_follows_and_repairs_the_processing(): void
    {
        $version = $this->upload();
        $this->remote->refuse = 'cover.jpg';
        $this->process($version);
        $url = "/flipbook/versions/{$version->id}";
        foreach (['status' => 'getJson', 'retry' => 'postJson', 'skip' => 'postJson'] as $action => $method) {
            $this->{$method}("$url/$action")->assertUnauthorized();
        }

        $this->actingAs(new GenericUser(['id' => 'reader']))->getJson("$url/status")->assertNotFound();
        $this->actingAs(new GenericUser(['id' => 'amal']));
        $answer = $this->getJson("$url/status")->assertOk()->assertJson(['status' => 'failed', 'step' => 'cover', 'can_skip' => true, 'wanted' => []]);
        self::assertStringContainsString('cover image', $answer->json('error'));
        self::assertStringNotContainsString('refused by the test', (string) $answer->getContent(), 'details are for administrators');

        $this->postJson("$url/retry")->assertOk()->assertJson(['status' => 'pending', 'step' => 'cover', 'error' => null]);
        $this->postJson("$url/retry")->assertConflict();
        $this->process($version);
        $this->postJson("$url/skip")->assertOk()->assertJson(['status' => 'pending', 'step' => 'share']);
        self::assertSame(RunResult::Finished, $this->process($version));
        $this->getJson("$url/status")->assertJson(['status' => 'ready', 'progress' => 100, 'can_skip' => false, 'wanted' => ['cover']]);
    }

    public function test_the_browser_of_the_publisher_sends_what_is_missing(): void
    {
        $this->withoutPrograms();
        $this->process($version = $this->upload(disk: 'books'));
        $url = "/flipbook/versions/{$version->id}";
        $this->postJson("$url/page-count", ['pages' => 1])->assertUnauthorized();
        $this->actingAs(new GenericUser(['id' => 'reader']))->postJson("$url/page-count", ['pages' => 1])->assertNotFound();

        $this->actingAs(new GenericUser(['id' => 'amal']));
        $this->getJson("$url/status")->assertJson(['wanted' => ['page_count', 'text', 'cover']]);
        $this->postJson("$url/page-count", ['pages' => 0])->assertUnprocessable();
        $this->postJson("$url/page-count", ['pages' => 1])->assertOk()->assertJson(['saved' => true]);
        $page = ['width' => 600, 'height' => 800, 'words' => [['hello', 50, 50, 90, 62]]];
        $this->postJson("$url/pages/1", $page)->assertOk()->assertJson(['saved' => true]);
        $this->postJson("$url/pages/2", $page)->assertUnprocessable()->assertJson(['error' => 'invalid']);
        $this->postJson("$url/pages/1", ['words' => [['hello', 'x']]] + $page)->assertUnprocessable();
        $this->post("$url/cover", ['cover' => UploadedFile::fake()->createWithContent('c.jpg', 'no image')])->assertUnprocessable();
        $this->post("$url/cover", ['cover' => UploadedFile::fake()->image('c.jpg', 300, 400)])->assertOk()->assertJson(['saved' => true]);
        self::assertSame('hello', $version->pages()->sole()->text);
        $this->getJson("$url/status")->assertJson(['wanted' => []]);
        $this->get("$url/files/cover.jpg")->assertOk();
    }

    public function test_too_many_pages_counted_by_the_browser_are_refused(): void
    {
        $this->withoutPrograms();
        $this->process($version = $this->upload(disk: 'books'));
        $this->actingAs(new GenericUser(['id' => 'amal']))->postJson("/flipbook/versions/{$version->id}/page-count", ['pages' => 5000])
            ->assertUnprocessable()->assertJson(['error' => 'too_many_pages']);
    }

    #[TestWith(['books'])]
    #[TestWith(['remote'])]
    public function test_deleting_removes_the_files(string $disk): void
    {
        $files = Storage::disk($disk);
        $files->put('flipbook/originals/ours.pdf', (string) file_get_contents($this->pdf(['one'])));
        $first = $this->upload(disk: $disk);
        $second = $first->publication->versions()->create([
            'number' => 2, 'disk' => $disk, 'original_path' => 'flipbook/originals/ours.pdf', 'original_bytes' => 1,
        ]);
        $other = $this->upload(disk: $disk, number: 3);
        foreach ([$first, $second, $other] as $version) {
            $this->process($version);
        }

        $second->delete();
        self::assertFalse($files->exists('flipbook/originals/ours.pdf'));
        self::assertTrue($files->exists($first->cover_path));
        $first->publication->delete();
        self::assertFalse($files->exists($first->cover_path));
        // This one was handed over by the site, which may still need it.
        self::assertTrue($files->exists($first->original_path));
        self::assertTrue($files->exists($other->cover_path));
        self::assertSame([$other->id], Version::query()->pluck('id')->all());
    }

    public function test_a_version_deleted_during_a_step_leaves_no_file(): void
    {
        $version = $this->upload(disk: 'books');
        while ($version->refresh()->step->value !== 'cover') {
            app(Processor::class)->runNext($version);
        }
        $covers = \Mockery::mock($this->app['filesystem']->disk('books'))->makePartial();
        $covers->shouldReceive('put')->andReturnUsing(function (string $path, $stream) use ($version): bool {
            $done = Storage::disk('plain')->writeStream($path, $stream);
            Version::query()->find($version->id)?->delete();
            // The step writes after the deletion.
            Storage::disk('plain')->put($path, 'late');

            return $done;
        });
        $this->app['filesystem']->set('plain', $this->app['filesystem']->disk('books'));
        $this->app['filesystem']->set('books', $covers);

        self::assertSame(RunResult::Busy, app(Processor::class)->runNext($version));
        self::assertSame(['uploads/1.pdf'], Storage::disk('plain')->allFiles());
    }

    public function test_temporary_folders_of_killed_runs_are_removed(): void
    {
        $old = sys_get_temp_dir().'/flipbook-work-0123456789abcdef';
        mkdir($old);
        touch("$old/web.pdf");
        touch($old, time() - 90_000);
        $new = new WorkFolder;
        try {
            $this->artisan('flipbook:clean')->expectsOutputToContain('Temporary folders removed: 1.');
            self::assertDirectoryDoesNotExist($old);
            self::assertDirectoryExists($new->path(''));
        } finally {
            $new->remove();
        }
    }
}
