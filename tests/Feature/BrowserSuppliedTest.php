<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Limits\PdfRejected;
use FlipbookKit\Models\VersionStatus;
use FlipbookKit\Processing\BrowserSupplied;
use FlipbookKit\Processing\Processor;
use FlipbookKit\Processing\RunResult;
use FlipbookKit\Processing\Step;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;

/** These also run on a PHP that may not start programs: see docker/test.sh. */
#[Group('no-programs')]
final class BrowserSuppliedTest extends ProcessingTestCase
{
    private BrowserSupplied $browser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutPrograms();
        $this->browser = app(BrowserSupplied::class);
    }

    public function test_without_programs_a_pdf_is_still_published_as_it_is(): void
    {
        $version = $this->upload();
        $this->artisan('flipbook:process')->assertSuccessful();

        $version->refresh();
        self::assertSame(VersionStatus::Ready, $version->status);
        self::assertSame([null, null, null, null], [$version->page_count, $version->text_source, $version->web_path, $version->cover_path]);
        self::assertSame($version->id, $version->publication()->first()->current_version_id);
        self::assertSame(['page_count', 'text', 'cover'], $this->browser->wanted($version));
    }

    public function test_a_file_that_is_not_a_pdf_is_refused_without_programs(): void
    {
        file_put_contents($file = $this->file(), 'hello');

        self::assertSame(RunResult::Failed, $this->process($version = $this->upload($file)));
        self::assertSame('rejections.not_a_pdf', $version->error_code);
    }

    /** The browser may answer before, during or after processing. */
    #[TestWith([0])]
    #[TestWith([2])]
    #[TestWith([5])]
    public function test_the_browser_fills_in_what_is_missing(int $steps): void
    {
        $version = $this->upload();
        for ($i = 0; $i < $steps; $i++) {
            app(Processor::class)->runNext($version);
        }

        self::assertTrue($this->browser->pageCount($version, 2));
        self::assertTrue($this->browser->page($version, 1, 600, 800, [['world', 90, 10, 120, 22], ['Hello', 50, 10, 85, 22]]));
        self::assertContains('text', $this->browser->wanted($version), 'page 2 is still missing');
        self::assertTrue($this->browser->page($version, 2, 600, 800, []));
        self::assertTrue($this->browser->page($version, 2, 600, 800, []), 'sending a page twice is fine');
        self::assertTrue($this->browser->cover($version, $this->jpeg()));
        self::assertSame([], $this->browser->wanted($version));
        self::assertFalse($this->browser->pageCount($version, 9));
        self::assertFalse($this->browser->cover($version, $this->jpeg()));
        $this->process($version);

        $version->refresh();
        self::assertSame([VersionStatus::Ready, 2, 'browser'], [$version->status, $version->page_count, $version->text_source]);
        self::assertSame(['Hello world', ''], $version->pages()->pluck('text')->all());
        self::assertSame($this->jpeg(), Storage::disk('remote')->get($version->cover_path));
        self::assertTrue(Storage::disk('remote')->exists($version->share_path));
        $this->assertNoWorkFoldersLeft();
    }

    public function test_too_many_pages_are_refused_even_when_only_the_browser_can_count(): void
    {
        config(['flipbook.limits.max_pages' => 2]);
        $version = $this->upload();
        $this->process($version);
        try {
            app(BrowserSupplied::class)->pageCount($version, 3);
            self::fail('It should have been refused.');
        } catch (PdfRejected) {
        }

        $version->refresh();
        self::assertSame([VersionStatus::Failed, Step::Check], [$version->status, $version->step]);
        self::assertStringContainsString('3 pages', (string) $version->errorMessage());
        self::assertNull($version->publication()->first()->current_version_id);
        app(Processor::class)->retry($version);
        self::assertSame(RunResult::Failed, $this->process($version), 'a retry does not get around the limit');
    }

    /** @return iterable<string, array{array<mixed>}> */
    public static function badPages(): iterable
    {
        yield 'page 0' => [[0, 600, 800, []]];
        yield 'past the end' => [[3, 600, 800, []]];
        yield 'no width' => [[1, 0, 800, []]];
        yield 'endless height' => [[1, 600, INF, []]];
        yield 'not a word' => [[1, 600, 800, ['word']]];
        yield 'text missing' => [[1, 600, 800, [[1, 2, 3, 4, 5]]]];
        yield 'place missing' => [[1, 600, 800, [['a', 1, 2, 3]]]];
        yield 'place is text' => [[1, 600, 800, [['a', 1, 2, 3, '4']]]];
        yield 'place is no number' => [[1, 600, 800, [['a', 1, 2, 3, NAN]]]];
        yield 'broken UTF-8' => [[1, 600, 800, [["\xFF", 1, 2, 3, 4]]]];
        yield 'huge word' => [[1, 600, 800, [[str_repeat('a', 1001), 1, 2, 3, 4]]]];
        yield 'too many words' => [[1, 600, 800, array_fill(0, 20_001, ['a', 1, 2, 3, 4])]];
    }

    #[DataProvider('badPages')]
    public function test_bad_pages_are_refused(array $page): void
    {
        $version = $this->upload();
        $this->browser->pageCount($version, 2);

        $this->expectException(InvalidArgumentException::class);
        $this->browser->page($version, ...$page);
    }

    public function test_bad_covers_are_refused(): void
    {
        $version = $this->upload();
        ob_start();
        imagepng(imagecreatetruecolor(9, 9));
        $png = (string) ob_get_clean();
        foreach (['', '<svg/>', $png, substr($this->jpeg(), 0, 200), $this->jpeg(3001, 5), $this->jpeg().str_repeat(' ', 5 * 1024 * 1024)] as $i => $bad) {
            try {
                $this->browser->cover($version, $bad);
                self::fail("Cover $i should have been refused.");
            } catch (InvalidArgumentException) {
            }
        }
        self::assertNull($version->refresh()->cover_path);
        $this->assertNoWorkFoldersLeft();
    }

    private function jpeg(int $width = 300, int $height = 400): string
    {
        ob_start();
        imagejpeg(imagecreatetruecolor($width, $height));

        return (string) ob_get_clean();
    }
}
