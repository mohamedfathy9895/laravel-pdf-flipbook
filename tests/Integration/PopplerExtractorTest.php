<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Integration;

use FlipbookKit\Extraction\PopplerExtractor;
use FlipbookKit\Extraction\TextQuality;
use FlipbookKit\Tests\Support\PdfBuilder;
use FlipbookKit\Tests\Support\TemporaryFiles;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

final class PopplerExtractorTest extends TestCase
{
    use TemporaryFiles;

    private const GLYPHS = ['a' => 'ا', 'k' => 'ك', 'l' => 'ل', 'm' => 'لم', 'f' => 'في', 'b' => 'ب', 'x' => "\u{FFFD}"];

    protected function setUp(): void
    {
        if (! (new PopplerExtractor)->available()) {
            getenv('FLIPBOOK_REQUIRE_TOOLS') ? self::fail('Poppler is missing.') : self::markTestSkipped('Poppler is not installed.');
        }
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_joined_letters_are_read_in_the_right_order(bool $xrefStream): void
    {
        // Drawn left to right: "في" then "الملك" to its right, so الملك is read first.
        $pdf = (new PdfBuilder(self::GLYPHS))->page([[115, 700, 'f'], [130, 700, 'klma']])->save($this->file(), $xrefStream);

        self::assertSame('الملك في', $this->read($pdf)[1]->text());
        self::assertStringContainsString('امللك', $this->withoutRepair($pdf), 'Poppler alone should still swap the letters');
    }

    public function test_joined_letters_stated_on_the_page_are_read_in_the_right_order(): void
    {
        // As Chrome saves "المشي": its last two letters are one glyph with /ActualText.
        $pdf = (new PdfBuilder(['a' => 'ا', 'l' => 'ل', 'm' => 'م', 'j' => "\u{FD1A}"]))
            ->page([[100, 700, 'j', 'شي'], [107.2, 700, 'mla']])->save($this->file());

        self::assertSame('المشي', $this->read($pdf)[1]->text());
        self::assertStringContainsString('الميش', $this->withoutRepair($pdf), 'Poppler alone should still swap the letters');
    }

    public function test_pages_without_usable_text_are_flagged(): void
    {
        $pdf = (new PdfBuilder(self::GLYPHS))->page([[100, 700, 'ab']])->page([])->page([[100, 700, 'xxab']])->save($this->file());
        $pages = $this->read($pdf);

        self::assertSame([TextQuality::Good, TextQuality::None, TextQuality::Unreadable], array_values(array_map(fn ($p) => $p->quality, $pages)));
        self::assertSame([600.0, 800.0], [$pages[1]->width, $pages[1]->height]);
    }

    public function test_words_are_placed_on_the_page_as_it_is_seen(): void
    {
        $crop = '/CropBox [50 100 550 750]';
        $pdf = (new PdfBuilder)->page([[100, 700, 'a']], $crop)->page([[100, 700, 'a']], "$crop /Rotate 90")->page([[100, 700, 'a']], '/Rotate 180')->save($this->file());
        $seen = array_map(static fn ($p): array => [$p->width, $p->height, round($p->lines[0][0]->left), round($p->lines[0][0]->top)], $this->read($pdf));

        // The baseline is 50 from the left and 50 from the top of what is left after cropping.
        self::assertSame([[500.0, 650.0, 50.0, 42.0], [650.0, 500.0, 598.0, 50.0]], [$seen[1], $seen[2]]);
        self::assertSame([600.0, 800.0], [$seen[3][0], $seen[3][1]]);
    }

    public function test_no_working_files_are_left_behind(): void
    {
        $before = glob(sys_get_temp_dir().'/flipbook-*', GLOB_ONLYDIR);
        $pdf = (new PdfBuilder(self::GLYPHS))->page([[100, 700, 'm']])->page([[100, 700, 'm']])->save($this->file());
        foreach ((new PopplerExtractor)->pages($pdf) as $page) {
            break;                              // stop early, as a cancelled job would
        }
        unset($page);
        try {
            iterator_to_array((new PopplerExtractor('/bin/false'))->pages($pdf));
            self::fail('a failing tool must be reported');
        } catch (ProcessFailedException) {
        }
        gc_collect_cycles();

        self::assertSame($before, glob(sys_get_temp_dir().'/flipbook-*', GLOB_ONLYDIR));
    }

    /** @return array<int, \FlipbookKit\Extraction\PageText> */
    private function read(string $pdf): array
    {
        return iterator_to_array((new PopplerExtractor)->pages($pdf));
    }

    private function withoutRepair(string $pdf): string
    {
        return (string) preg_replace('~[\x{200E}\x{200F}\x{202A}-\x{202E}]~u', '', (new Process(['pdftotext', '-enc', 'UTF-8', $pdf, '-']))->mustRun()->getOutput());
    }
}
