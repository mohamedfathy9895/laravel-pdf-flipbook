<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Http\Assets;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Version;
use FlipbookKit\Processing\Processor;
use FlipbookKit\Processing\RunResult;
use FlipbookKit\Tests\Support\PdfBuilder;
use FlipbookKit\Tests\Support\RemoteDisk;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/** Every test has an empty disk that behaves like S3, and one that is local. */
abstract class ProcessingTestCase extends TestCase
{
    protected RemoteDisk $remote;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->remote, $disk] = RemoteDisk::make($this->folder());
        Storage::set('remote', $disk);
        config(['filesystems.disks.books' => ['driver' => 'local', 'root' => $this->folder()], 'flipbook.storage.disk' => 'books']);
    }

    protected function upload(?string $pdf = null, string $disk = 'remote', ?Publication $publication = null, int $number = 1): Version
    {
        $pdf ??= $this->pdf(['one', 'two', 'three']);
        Storage::disk($disk)->put($path = "uploads/$number.pdf", (string) file_get_contents($pdf));

        return ($publication ?? Publication::create(['title' => 'Test', 'state' => 'published']))->versions()->create([
            'number' => $number, 'disk' => $disk, 'original_path' => $path, 'original_bytes' => filesize($pdf),
        ]);
    }

    /** Copies the scripts into a public folder of this test's own. */
    protected function publishAssets(): void
    {
        foreach (Assets::toPublish($public = $this->folder()) as $from => $to) {
            (new Filesystem)->copyDirectory($from, $to);
        }
        $this->app->usePublicPath($public);
    }

    /** @param list<string> $pages the word on each page */
    protected function pdf(array $pages): string
    {
        $pdf = new PdfBuilder;
        foreach ($pages as $word) {
            $pdf->page([[50, 700, $word]]);
        }

        return $pdf->save($this->file());
    }

    /** Runs steps until the version is ready or has failed. */
    protected function process(Version $version): RunResult
    {
        do {
            $result = app(Processor::class)->runNext($version);
        } while ($result === RunResult::Advanced);

        return $result;
    }

    /** Leaves the server without any program, whether or not PHP may start them. */
    protected function withoutPrograms(): void
    {
        if (function_exists('proc_open')) {
            config([
                'flipbook.ghostscript.binary' => 'no-such-gs', 'flipbook.poppler.pdftotext' => 'no-such-pdftotext',
                'flipbook.poppler.pdfinfo' => 'no-such-pdfinfo', 'flipbook.poppler.pdftoppm' => 'no-such-pdftoppm',
            ]);
        }
    }

    protected function assertNoWorkFoldersLeft(): void
    {
        self::assertSame([], glob(sys_get_temp_dir().'/flipbook-work-*'));
    }
}
