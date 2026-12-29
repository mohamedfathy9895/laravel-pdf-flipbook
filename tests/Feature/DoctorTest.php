<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Doctor\DeliveryCheck;
use FlipbookKit\Doctor\Doctor;
use FlipbookKit\Doctor\Finding;
use FlipbookKit\Doctor\Level;
use FlipbookKit\Http\Assets;
use FlipbookKit\Processing\Claim;
use FlipbookKit\Processing\TaskLog;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;

final class DoctorTest extends ProcessingTestCase
{
    /** @var array<string, string>|null what the web server adds to the answers of the site, or null when it is down */
    private ?array $server = [];

    private int $status = 0;

    /** The doctor calls the site over HTTP. Here the site answers without a web server. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->publishAssets();
        Http::preventStrayRequests();
        Http::fake(function (Request $request): PromiseInterface {
            if ($this->server === null) {
                throw new ConnectionException('Connection refused');
            }
            $range = $request->header('Range')[0] ?? '';
            $answer = $this->get($request->url(), $this->status === 200 ? [] : ['Range' => $range]);

            return Http::response($answer->streamedContent(), $answer->getStatusCode(), $this->server + $answer->headers->all());
        });
    }

    public function test_a_good_server_passes(): void
    {
        app(TaskLog::class)->ran(TaskLog::CRON);

        foreach ($this->examine() as $finding) {
            self::assertSame(Level::Ok, $finding->level, "$finding->subject: $finding->message");
            self::assertSame('', $finding->fix);
        }
        $this->artisan('flipbook:doctor')->expectsOutput('Errors: 0. Warnings: 0.')->assertSuccessful();
        self::assertSame([], $this->app['filesystem']->disk('books')->allFiles(), 'the test file is removed');
    }

    public function test_a_cache_in_sqlite_is_a_warning(): void
    {
        config([
            'cache.default' => 'database', 'cache.stores.database' => ['driver' => 'database', 'connection' => 'small', 'table' => 'cache'],
            'database.connections.small' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        self::assertStringContainsString('CACHE_STORE=file', $this->assertFinding('Cache', Level::Warning, 'SQLite')->fix);

        config(['database.connections.small.driver' => 'mysql']);
        $this->assertFinding('Cache', Level::Ok, '');
    }

    /** Runs on a normal PHP and on one that may not start programs. */
    #[Group('no-programs')]
    public function test_missing_programs_are_warnings_because_publishing_still_works(): void
    {
        app(TaskLog::class)->ran(TaskLog::CRON);
        $this->withoutPrograms();
        $subjects = function_exists('proc_open') ? ['Ghostscript', 'Poppler pdftotext', 'Poppler pdfinfo', 'Poppler pdftoppm'] : ['Programs'];
        foreach ($subjects as $subject) {
            $this->assertFinding($subject, Level::Warning, '');
        }
        $this->artisan('flipbook:doctor')->assertSuccessful();
    }

    public function test_programs_that_are_off_old_or_the_wrong_ones_are_named(): void
    {
        config([
            'flipbook.ghostscript.binary' => $this->script('echo 9.27'),
            'flipbook.poppler.pdftotext' => $this->script('echo "pdftotext version 4.04 [www.xpdfreader.com]" >&2'),
            'flipbook.poppler.pdfinfo' => '',
        ]);
        $this->assertFinding('Ghostscript', Level::Warning, '9.27 is too old');
        $this->assertFinding('Poppler pdftotext', Level::Warning, 'not from Poppler');
        $this->assertFinding('Poppler pdfinfo', Level::Warning, 'Turned off');
    }

    /** @param array<string, string> $ini */
    #[TestWith([['file_uploads' => '0'], Level::Error, 'refuses all uploads'])]
    #[TestWith([['upload_max_filesize' => '512K', 'post_max_size' => '8M'], Level::Error, '0.5 MB'])]
    #[TestWith([['upload_max_filesize' => '8M', 'post_max_size' => '100K'], Level::Error, '0.1 MB'])]
    #[TestWith([['upload_max_filesize' => '2M', 'post_max_size' => '0'], Level::Ok, '2 MB'])]
    #[TestWith([['upload_max_filesize' => '1G', 'post_max_size' => '8M'], Level::Ok, '8 MB'])]
    public function test_upload_limits_of_php(array $ini, Level $level, string $message): void
    {
        $this->assertFinding('Uploads', $level, $message, $ini + ['file_uploads' => '1']);
    }

    public function test_the_web_server_is_asked_for_part_of_a_file(): void
    {
        $this->assertFinding('Web server', Level::Ok, 'Sends parts of files');
        $this->server = ['x-flipbook-upload-limit' => '65536'];
        $this->assertFinding('Web server', Level::Error, '0.1 MB');
        $this->server = ['x-flipbook-upload-limit' => ''];
        $this->assertFinding('Web server', Level::Warning, 'another answer');
        $this->server = null;
        $this->assertFinding('Web server', Level::Warning, 'Connection refused');
        [$this->server, $this->status] = [[], 200];
        $this->assertFinding('Web server', Level::Warning, 'Does not send parts');
    }

    public function test_scripts_that_were_not_published_are_an_error(): void
    {
        file_put_contents(public_path(Assets::FOLDER.'/read.js'), 'old');
        self::assertStringContainsString('vendor:publish', $this->assertFinding('Scripts', Level::Error, 'read.js')->fix);
    }

    public function test_only_the_doctor_can_use_its_address(): void
    {
        $this->app['filesystem']->disk('books')->put('secret.txt', 'secret');
        $this->get('/flipbook/check?path=secret.txt')->assertForbidden();
        $url = $this->app['url']->temporarySignedRoute('flipbook.check', now()->addMinute(), ['path' => 'flipbook/a'], false);
        $this->get(str_replace('flipbook%2Fa', 'secret.txt', $url))->assertForbidden();
    }

    #[TestWith(['no-such-disk'])]
    #[TestWith([''])]
    #[TestWith(['refusing'])]
    public function test_a_disk_that_does_not_work_is_an_error(string $disk): void
    {
        $this->app['filesystem']->set('refusing', \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class, [
            'put' => false, 'get' => null, 'delete' => true,
        ]));
        config(['flipbook.storage.disk' => $disk, 'filesystems.default' => null]);

        $this->assertFinding("Disk \"$disk\"", Level::Error, 'Does not work');
        $this->artisan('flipbook:doctor')->assertFailed();
    }

    public function test_a_full_disk_is_a_warning(): void
    {
        config(['flipbook.limits.max_megabytes' => 10 ** 12]);
        $this->assertFinding('Disk "books"', Level::Warning, 'MB free');
        $this->assertFinding('Temporary folder', Level::Warning, 'MB free');
    }

    public function test_missing_tables_are_an_error_and_the_rest_is_still_checked(): void
    {
        Schema::drop('flipbook_tasks');
        try {
            $this->assertFinding('Database', Level::Error, 'flipbook_tasks');
            $this->artisan('flipbook:doctor')->assertFailed();
        } finally {
            // MySQL commits when a table changes, so put things back by hand.
            $migration = require __DIR__.'/../../database/migrations/2026_01_01_000001_create_flipbook_tables.php';
            $migration->down();
            $migration->up();
        }
    }

    public function test_it_tells_whether_cron_runs(): void
    {
        $this->assertFinding('Processing', Level::Error, 'Cron has never run');
        $this->artisan('flipbook:doctor')->assertFailed();

        $this->artisan('flipbook:process');
        $this->assertFinding('Processing', Level::Ok, 'Cron last ran');
        $this->travel(3)->hours();
        $this->assertFinding('Processing', Level::Error, '3 hours ago');
    }

    public function test_it_tells_whether_a_worker_runs(): void
    {
        config(['flipbook.processing.mode' => 'queue', 'flipbook.processing.connection' => 'database', 'flipbook.processing.queue' => 'books']);
        app(TaskLog::class)->ran(TaskLog::CRON);
        $error = $this->assertFinding('Processing', Level::Error, 'worker has never run');
        self::assertStringContainsString('queue:work database --queue=books', $error->fix);

        app(TaskLog::class)->ran(TaskLog::WORKER);
        $this->assertFinding('Processing', Level::Ok, 'worker last ran');
        $this->travel(20)->minutes();
        $this->assertFinding('Processing', Level::Error, '20 minutes ago');
        Claim::take($this->upload(), 60);
        $this->assertFinding('Processing', Level::Ok, '20 minutes ago');
    }

    #[TestWith([['mode' => 'queue', 'connection' => 'sync'], Level::Warning, 'makes the publisher wait'])]
    #[TestWith([['mode' => 'queue', 'connection' => 'nowhere'], Level::Error, 'nowhere'])]
    #[TestWith([['mode' => 'magic'], Level::Error, 'must be'])]
    public function test_wrong_processing_settings_are_named(array $settings, Level $level, string $message): void
    {
        config(['flipbook.processing' => $settings]);
        $this->assertFinding('Processing', $level, $message);
    }

    public function test_failed_uploads_are_counted(): void
    {
        file_put_contents($file = $this->file(), 'no pdf');
        $this->process($this->upload($file));

        $this->assertFinding('Uploads so far', Level::Warning, 'Failed: 1');
    }

    /** @return list<Finding> */
    private function examine(array $ini = []): array
    {
        $doctor = app(Doctor::class);
        if ($ini !== []) {
            $doctor = new Doctor(app('config'), app('db')->connection(), app('filesystem'), app(TaskLog::class), app(DeliveryCheck::class), app(Assets::class), $ini);
        }

        return iterator_to_array($doctor->examine(), false);
    }

    private function assertFinding(string $subject, Level $level, string $message, array $ini = []): Finding
    {
        foreach ($this->examine($ini) as $finding) {
            if ($finding->subject === $subject) {
                self::assertSame($level, $finding->level, $finding->message);
                self::assertStringContainsString($message, $finding->message);
                self::assertSame($level === Level::Ok, $finding->fix === '');

                return $finding;
            }
        }
        self::fail("Nothing was said about: $subject");
    }
}
