<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Http\Access;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Upload;
use FlipbookKit\Models\Version;
use FlipbookKit\Processing\ProcessVersion;
use FlipbookKit\Processing\RunResult;
use FlipbookKit\Uploads\PartSize;
use FlipbookKit\Uploads\Refusal;
use FlipbookKit\Uploads\UploadRefused;
use FlipbookKit\Uploads\Uploads;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;

final class UploadTest extends ProcessingTestCase
{
    private const PART = 64 * 1024;

    protected function setUp(): void
    {
        parent::setUp();
        config(['flipbook.uploads.disk' => 'books']);
        Gate::define(Access::PUBLISH, static fn (GenericUser $user, ?Publication $publication = null): bool => $user->id !== 'reader');
        $this->actingAs(new GenericUser(['id' => 'amal']));
    }

    #[TestWith(['books', 'books'])]
    #[TestWith(['remote', 'remote'])]
    #[TestWith(['books', 'remote'])]
    public function test_parts_in_any_order_become_a_version_that_can_be_read(string $parts, string $disk): void
    {
        config(['flipbook.uploads.disk' => $parts, 'flipbook.storage.disk' => $disk]);
        $pdf = $this->largePdf();
        $start = $this->start($pdf, ['title' => 'العدد السابع', 'direction' => 'rtl'])->assertOk();
        self::assertSame(3, (int) ceil(strlen($pdf) / self::PART));
        self::assertSame([], $start->json('received'));

        $id = $start->json('id');
        foreach ([2, 0, 1, 0] as $number) {
            $this->part($id, $pdf, $number)->assertOk();
        }
        $this->getJson("/flipbook/uploads/$id")->assertOk()->assertJson(['received' => [0, 1, 2], 'complete' => false]);
        $answer = $this->finish($id, $pdf)->assertCreated()
            ->assertJsonPath('version.status', 'pending')->assertJsonPath('version.publication.title', 'العدد السابع');

        $version = Version::query()->sole();
        self::assertSame($pdf, Storage::disk($disk)->get($version->original_path));
        self::assertSame([1, strlen($pdf), 'rtl'], [$version->number, $version->original_bytes, $version->publication->direction]);
        self::assertSame([$version->original_path], Storage::disk($disk)->allFiles(), 'the parts are removed');
        self::assertSame(RunResult::Finished, $this->process($version));

        // A browser that did not get the answer asks again.
        self::assertSame($answer->json('version.id'), $this->finish($id, $pdf)->assertCreated()->json('version.id'));
        $this->part($id, $pdf, 1)->assertOk();
        self::assertSame([1, 1], [Version::query()->count(), Publication::query()->count()]);
        $this->assertNoWorkFoldersLeft();
    }

    public function test_an_upload_goes_on_after_a_reload(): void
    {
        $pdf = $this->largePdf();
        $id = $this->start($pdf)->json('id');
        $this->part($id, $pdf, 1);
        $this->travel(20)->hours();
        $this->part($id, $pdf, 0);
        $this->travel(20)->hours();

        $this->start($pdf)->assertJson(['id' => $id, 'received' => [0, 1]]);
        // Another file, or the same one for another purpose, is another upload.
        self::assertNotSame($id, $this->start($pdf, ['modified' => 5])->json('id'));
        $publication = Publication::create(['title' => 'Other']);
        self::assertNotSame($id, $this->start($pdf, ['publication' => $publication->id])->json('id'));
    }

    public function test_only_the_uploader_can_go_on(): void
    {
        $pdf = $this->largePdf();
        $id = $this->start($pdf)->json('id');
        $this->part($id, $pdf, 0);

        foreach (['omar', 'AMAL'] as $other) {
            $this->actingAs(new GenericUser(['id' => $other]));
            $this->getJson("/flipbook/uploads/$id")->assertNotFound();
            $this->part($id, $pdf, 1)->assertNotFound();
            $this->finish($id, $pdf)->assertNotFound();
            $this->deleteJson("/flipbook/uploads/$id")->assertNotFound();
            $this->start($pdf)->assertJson(['received' => []]);
        }
        self::assertSame([0], Upload::query()->where('token', $id)->sole()->received());
    }

    public function test_only_publishers_can_upload(): void
    {
        $pdf = $this->largePdf();
        $id = $this->start($pdf)->json('id');

        $this->actingAs(new GenericUser(['id' => 'reader']));
        $this->start($pdf)->assertForbidden();
        $this->start($pdf, ['publication' => 999])->assertForbidden();
        // Someone who may no longer publish cannot complete what they began.
        Gate::define(Access::PUBLISH, static fn (): bool => false);
        $this->actingAs(new GenericUser(['id' => 'amal']));
        $this->part($id, $pdf, 0)->assertForbidden();
        $this->finish($id, $pdf)->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->start($pdf)->assertUnauthorized();
        $this->getJson("/flipbook/uploads/$id")->assertUnauthorized();
    }

    public function test_nobody_can_upload_until_the_site_says_who(): void
    {
        $this->app->forgetInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
        Gate::clearResolvedInstances();
        $this->start($this->largePdf())->assertForbidden();
    }

    public function test_the_site_can_decide_for_each_publication(): void
    {
        [$mine, $other] = [Publication::create(['title' => 'Mine']), Publication::create(['title' => 'Other'])];
        Gate::define(Access::PUBLISH, static fn (GenericUser $user, ?Publication $publication): bool => $publication?->title === 'Mine');

        $this->start($this->largePdf(), ['publication' => $mine->id])->assertOk();
        $this->start($this->largePdf(), ['publication' => $other->id])->assertForbidden();
        $this->start($this->largePdf())->assertForbidden();
    }

    public function test_a_new_pdf_for_a_publication_is_its_next_version(): void
    {
        $old = $this->upload(number: 4);
        $this->process($old);
        $pdf = $this->largePdf();
        $id = $this->start($pdf, ['publication' => $old->publication_id])->json('id');
        $this->parts($id, $pdf);
        $this->finish($id, $pdf)->assertCreated()->assertJsonPath('version.number', 5);

        self::assertSame($old->id, $old->publication()->first()->current_version_id, 'the old one stays online');
        $this->start($pdf, ['publication' => 999])->assertNotFound();
    }

    public function test_a_publication_deleted_meanwhile_ends_the_upload(): void
    {
        $publication = Publication::create(['title' => 'Short life']);
        $pdf = $this->largePdf();
        $id = $this->start($pdf, ['publication' => $publication->id])->json('id');
        $this->parts($id, $pdf);
        $publication->delete();

        $this->finish($id, $pdf)->assertStatus(410)->assertJson(['error' => 'publication_gone']);
        self::assertSame([], Storage::disk('books')->allFiles());
        self::assertSame(0, Upload::query()->count() + Version::query()->count());
    }

    public function test_limits_hold_before_and_during_the_upload(): void
    {
        config(['flipbook.limits.max_megabytes' => 1]);
        $this->start('', ['bytes' => 1024 * 1024 + 1])->assertUnprocessable()->assertJson(['error' => 'too_large']);
        $this->start('', ['bytes' => 0])->assertUnprocessable()->assertJson(['error' => 'empty']);
        $this->start('', ['bytes' => 'many'])->assertUnprocessable()->assertJsonValidationErrorFor('bytes');

        $pdf = $this->largePdf();
        $id = $this->start($pdf)->json('id');
        // More than was announced, in one part or in another one.
        $this->part($id, $pdf, 0, substr($pdf, 0, self::PART + 1))->assertUnprocessable()->assertJson(['error' => 'part_damaged']);
        $this->part($id, $pdf, 2, substr($pdf, 0, self::PART))->assertUnprocessable();
        $this->part($id, $pdf, 3, 'x')->assertNotFound();

        // The site lowers its limit.
        config(['flipbook.limits.max_megabytes' => 0]);
        // Within one test Laravel keeps the controller, with the old limit.
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $route->flushController();
        }
        $this->part($id, $pdf, 0)->assertUnprocessable()->assertJson(['error' => 'too_large']);
        $this->finish($id, $pdf)->assertUnprocessable();
        self::assertSame([], Storage::disk('books')->allFiles());
    }

    public function test_a_file_that_is_not_a_pdf_is_refused_with_the_first_part(): void
    {
        $file = str_repeat('no pdf ', 20_000);
        $id = $this->start($file)->json('id');
        $this->part($id, $file, 1)->assertOk();

        $this->app->setLocale('ar');
        $this->part($id, $file, 0)->assertUnprocessable()->assertJson(['error' => 'not_a_pdf', 'message' => 'هذا الملف ليس بصيغة PDF.']);
        $this->getJson("/flipbook/uploads/$id")->assertNotFound();
        self::assertSame([], Storage::disk('books')->allFiles());
    }

    public function test_damaged_parts_and_files_are_noticed(): void
    {
        $pdf = $this->largePdf();
        $id = $this->start($pdf)->json('id');
        $this->part($id, $pdf, 0)->assertOk();
        $this->part($id, $pdf, 1, strrev(substr($pdf, self::PART, self::PART)), hash('sha256', substr($pdf, self::PART, self::PART)))
            ->assertUnprocessable()->assertJson(['error' => 'part_damaged']);
        $this->postJson("/flipbook/uploads/$id/parts/1", ['sha256' => str_repeat('0', 64)])->assertUnprocessable()->assertJson(['error' => 'part_damaged']);
        $this->post("/flipbook/uploads/$id/parts/1", ['part' => UploadedFile::fake()->createWithContent('p', 'x'), 'sha256' => 'x'], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrorFor('sha256');
        $this->finish($id, $pdf)->assertConflict()->assertJson(['error' => 'incomplete']);

        // Each part is sound, but one belongs to another state of the file.
        $this->part($id, $pdf, 1, strrev(substr($pdf, self::PART, self::PART)))->assertOk();
        $this->part($id, $pdf, 2)->assertOk();
        $this->finish($id, $pdf)->assertUnprocessable()->assertJson(['error' => 'file_damaged']);
        $this->getJson("/flipbook/uploads/$id")->assertNotFound();
        self::assertSame([[], 0], [Storage::disk('books')->allFiles(), Version::query()->count()]);
    }

    public function test_a_part_larger_than_php_allows_is_told_apart(): void
    {
        $id = $this->start($pdf = $this->largePdf())->json('id');
        $part = new UploadedFile($this->pdf(['x']), 'part', null, UPLOAD_ERR_INI_SIZE, true);
        $this->post("/flipbook/uploads/$id/parts/0", ['part' => $part, 'sha256' => hash('sha256', $pdf)], ['Accept' => 'application/json'])
            ->assertStatus(413)->assertJson(['error' => 'part_too_large']);

        config(['flipbook.uploads.part_megabytes' => 1]);
        $large = str_repeat('x', 300_000);
        $first = $this->start($large, ['part_bytes' => 200_000])->assertJson(['part_bytes' => 200_000])->json('id');
        // Asked for smaller ones, the server begins again.
        self::assertNotSame($first, $this->start($large, ['part_bytes' => 100_000])->assertJson(['part_bytes' => 100_000])->json('id'));
        $this->getJson("/flipbook/uploads/$first")->assertNotFound();
        $this->start($large, ['modified' => 9, 'part_bytes' => 1])->assertJson(['part_bytes' => PartSize::LEAST]);
    }

    public function test_while_one_request_finishes_the_others_wait(): void
    {
        $pdf = $this->largePdf();
        $id = $this->start($pdf)->json('id');
        $this->parts($id, $pdf);
        $row = Upload::query()->where('token', $id)->sole();
        Upload::query()->whereKey($row->id)->update(['claim' => 'someone', 'claimed_until' => now()->getTimestamp() + 600]);

        $this->finish($id, $pdf)->assertConflict()->assertJson(['error' => 'busy']);
        $this->deleteJson("/flipbook/uploads/$id")->assertConflict();
        $this->travel(25)->hours();
        Upload::query()->whereKey($row->id)->update(['claimed_until' => now()->getTimestamp() + 1]);
        self::assertSame(0, app(Uploads::class)->clean());

        // That request died.
        $this->travel(2)->seconds();
        Upload::query()->whereKey($row->id)->update(['expires_at' => now()->getTimestamp() + 60]);
        $this->finish($id, $pdf)->assertCreated();
    }

    public function test_a_request_that_was_overtaken_changes_nothing(): void
    {
        $pdf = $this->largePdf();
        $id = $this->start($pdf)->json('id');
        $this->parts($id, $pdf);
        $row = Upload::query()->where('token', $id)->sole();
        // While the file is being saved, another request takes over.
        $disk = \Mockery::mock(Storage::disk('books'))->makePartial();
        $disk->shouldReceive('put')->once()->andReturnUsing(function (string $path, $stream) use ($row): bool {
            Upload::query()->whereKey($row->id)->update(['claim' => 'other']);

            return Storage::disk('books')->writeStream($path, $stream);
        });
        config(['flipbook.storage.disk' => 'watched']);
        $this->app['filesystem']->set('watched', $disk);

        try {
            app(Uploads::class)->finish($row, hash('sha256', $pdf));
            self::fail('It should have been refused.');
        } catch (UploadRefused $e) {
            self::assertSame(Refusal::Busy, $e->reason);
        }
        self::assertSame(0, Version::query()->count());
        self::assertCount(4, Storage::disk('books')->allFiles(), 'the file and parts of the other request are left alone');
    }

    public function test_after_a_disk_error_finishing_can_be_repeated(): void
    {
        config(['flipbook.storage.disk' => 'remote']);
        $pdf = $this->largePdf();
        $id = $this->start($pdf)->json('id');
        $this->parts($id, $pdf);
        $this->remote->refuse = "$id.pdf";
        $this->finish($id, $pdf)->assertServerError();
        self::assertSame(0, Version::query()->count() + Publication::query()->count());

        $this->remote->refuse = '';
        $this->finish($id, $pdf)->assertCreated();
    }

    public function test_abandoned_uploads_are_cleaned_up(): void
    {
        $pdf = $this->largePdf();
        $old = $this->start($pdf)->json('id');
        $this->part($old, $pdf, 0);
        $this->travel(12)->hours();
        $new = $this->start($pdf, ['modified' => 2])->json('id');
        $this->part($new, $pdf, 0);
        $this->travel(13)->hours();

        $this->getJson("/flipbook/uploads/$old")->assertNotFound();
        $this->artisan('flipbook:clean')->expectsOutputToContain('Uploads removed: 1.')->assertSuccessful();
        self::assertSame([$new], Upload::query()->pluck('token')->all());
        self::assertCount(1, Storage::disk('books')->allFiles());

        // Sites without cron are cleaned by the next upload.
        $this->travel(25)->hours();
        $this->start($pdf, ['modified' => 3]);
        self::assertSame([], Storage::disk('books')->allFiles());
        self::assertSame(1, Upload::query()->count());
    }

    public function test_an_upload_can_be_cancelled(): void
    {
        $pdf = $this->largePdf();
        $id = $this->start($pdf)->json('id');
        $this->part($id, $pdf, 0);
        $this->deleteJson("/flipbook/uploads/$id")->assertNoContent();
        self::assertSame([], Storage::disk('books')->allFiles());
        self::assertSame(0, Upload::query()->count());
    }

    public function test_with_a_queue_the_job_is_sent_once(): void
    {
        config(['flipbook.processing.mode' => 'queue']);
        Queue::fake();
        $pdf = $this->largePdf();
        $id = $this->start($pdf)->json('id');
        $this->parts($id, $pdf);
        $this->finish($id, $pdf);
        $this->finish($id, $pdf);
        Queue::assertPushed(ProcessVersion::class, 1);
    }

    public function test_the_size_of_parts_follows_the_limits_of_php(): void
    {
        self::assertSame(2 * 1024 * 1024, PartSize::phpLimit(['upload_max_filesize' => '2M', 'post_max_size' => '8M']));
        self::assertSame(1024 * 1024, PartSize::phpLimit(['upload_max_filesize' => '2M', 'post_max_size' => '1M']));
        self::assertSame(2 * 1024 * 1024, PartSize::phpLimit(['upload_max_filesize' => '2M', 'post_max_size' => '0']));
        self::assertLessThan(PartSize::phpLimit(), PartSize::choose(PHP_INT_MAX));
    }

    /** @param array<string, mixed> $more */
    private function start(string $content, array $more = []): TestResponse
    {
        return $this->postJson('/flipbook/uploads', $more + [
            'name' => 'issue.pdf', 'bytes' => strlen($content), 'modified' => 1, 'part_bytes' => self::PART, 'state' => 'published',
        ]);
    }

    private function part(string $id, string $content, int $number, ?string $sent = null, ?string $sha256 = null): TestResponse
    {
        $sent ??= substr($content, $number * self::PART, self::PART);

        return $this->post("/flipbook/uploads/$id/parts/$number", [
            'part' => UploadedFile::fake()->createWithContent('part', $sent), 'sha256' => $sha256 ?? hash('sha256', $sent),
        ], ['Accept' => 'application/json']);
    }

    private function parts(string $id, string $content): void
    {
        foreach ([0, 1, 2] as $number) {
            $this->part($id, $content, $number)->assertOk();
        }
    }

    private function finish(string $id, string $content): TestResponse
    {
        return $this->postJson("/flipbook/uploads/$id/finish", ['sha256' => hash('sha256', $content)]);
    }

    /** A PDF of three parts, most of it a comment. */
    private function largePdf(): string
    {
        $pdf = (string) file_get_contents($this->pdf(['one', 'two']));
        $filler = "%PDF-1.5\n%".str_repeat('0123456789abcde', 10_000)."\n";
        // The filler comes before the objects, so the index moves by its length.
        $move = strlen($filler) - strlen("%PDF-1.5\n");
        $pdf = $filler.substr($pdf, strlen("%PDF-1.5\n"));
        $pdf = preg_replace_callback('/^(\d{10}) 00000 n /m', static fn (array $m): string => sprintf('%010d 00000 n ', (int) $m[1] + $move), $pdf);

        return (string) preg_replace_callback('/startxref\n(\d+)/', static fn (array $m): string => "startxref\n".((int) $m[1] + $move), (string) $pdf);
    }
}
