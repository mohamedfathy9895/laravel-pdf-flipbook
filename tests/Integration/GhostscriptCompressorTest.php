<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Integration;

use FlipbookKit\Compression\GhostscriptCompressor;
use FlipbookKit\Compression\NullCompressor;
use FlipbookKit\Compression\Outcome;
use FlipbookKit\Tests\Support\PdfBuilder;
use FlipbookKit\Tests\Support\PhotoPdf;
use FlipbookKit\Tests\Support\TemporaryFiles;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class GhostscriptCompressorTest extends TestCase
{
    use TemporaryFiles;

    protected function setUp(): void
    {
        if (! (new GhostscriptCompressor)->available()) {
            getenv('FLIPBOOK_REQUIRE_TOOLS') ? self::fail('Ghostscript is missing.') : self::markTestSkipped('Ghostscript is not installed.');
        }
    }

    public function test_a_heavy_pdf_becomes_smaller_and_keeps_its_pages(): void
    {
        $source = PhotoPdf::save($this->file(), 3);
        $hash = md5_file($source);
        $result = (new GhostscriptCompressor(threshold: 1000))->compress($source, $target = $this->file());

        self::assertSame(Outcome::Compressed, $result->outcome, $result->detail);
        self::assertSame(3, $result->pages);
        self::assertSame(filesize($target), $result->after);
        self::assertLessThan($result->before / 10, $result->after);
        self::assertSame(3, (new GhostscriptCompressor)->pageCount($target));
        self::assertSame($hash, md5_file($source), 'the original must not change');
    }

    public function test_the_first_pages_tell_nothing_of_the_others(): void
    {
        $pages = new PdfBuilder;
        foreach (['one', 'two', 'three', 'four'] as $word) {
            $pages->page([[50, 700, $word]]);
        }
        file_put_contents($attached = $this->file(), 'SECRETFILE');
        // A table of contents, a link from page 1 to page 4, and a file inside.
        $marks = '[/Title (SECRETCHAPTER) /Page 4 /OUT pdfmark [/_objdef {f} /type /stream /OBJ pdfmark [{f} (SECRETFILE) /PUT pdfmark '
            .'[{f} << /Type /EmbeddedFile >> /PUT pdfmark [/Name (SECRETNAME) /FS << /Type /Filespec /F (SECRETNAME) /EF << /F {f} >> >> /EMBED pdfmark '
            .'[/Dest /SECRETPLACE /Page 4 /View [/XYZ null null null] /DEST pdfmark';
        $source = $this->file();
        $run = static function (array $arguments, string $target): string {
            (new Process(['gs', '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-sDEVICE=pdfwrite', '-dCompatibilityLevel=1.4', '-dCompressPages=false', '-dCompressStreams=false', "-sOutputFile=$target", ...$arguments]))->mustRun();

            return (string) file_get_contents($target);
        };
        $whole = $run(['-c', $marks, '-f', $pages->save($this->file())], $source);
        foreach (['SECRETCHAPTER', 'SECRETFILE', 'SECRETNAME'] as $secret) {
            self::assertStringContainsString($secret, $whole, 'nothing would be tested');
        }

        $ghostscript = new GhostscriptCompressor;
        self::assertTrue($ghostscript->firstPages($source, $target = $this->file(), 2));
        self::assertSame(2, $ghostscript->pageCount($target));
        self::assertStringNotContainsString('SECRET', file_get_contents($target).$run([$target], $this->file()));
        // More pages than there are.
        self::assertFalse($ghostscript->firstPages($source, $this->file(), 9));
    }

    public function test_a_light_pdf_is_left_alone(): void
    {
        $source = PhotoPdf::save($this->file(), 1, 50);
        $result = (new GhostscriptCompressor)->compress($source, $target = $this->file());

        self::assertSame(Outcome::BelowThreshold, $result->outcome);
        self::assertFileDoesNotExist($target);
    }

    public function test_the_original_is_kept_when_the_copy_is_not_smaller(): void
    {
        $source = (new PdfBuilder)->page([[50, 700, 'abc']])->save($this->file());
        $result = (new GhostscriptCompressor(threshold: 0))->compress($source, $target = $this->file());

        self::assertSame(Outcome::NotSmaller, $result->outcome);
        self::assertSame($result->before, $result->after);
        self::assertFileDoesNotExist($target);
    }

    public function test_a_file_that_is_not_a_pdf_is_never_reported_as_compressed(): void
    {
        file_put_contents($source = $this->file(), str_repeat("not a pdf\n", 5000));
        $result = (new GhostscriptCompressor(threshold: 0))->compress($source, $target = $this->file());

        self::assertFalse($result->compressed());
        self::assertFileDoesNotExist($target);
        self::assertNull((new GhostscriptCompressor)->pageCount($source));
    }

    /** Stand-ins for a Ghostscript that misbehaves in ways the real one rarely does. */
    #[TestWith(['exit 1', Outcome::ToolFailed])]
    #[TestWith(['exec sleep 5', Outcome::TimedOut])]
    #[TestWith(['case "$*" in *pdfwrite*) echo x > "$out";; *) echo unknown;; esac', Outcome::PagesUnknown])]
    #[TestWith(['case "$*" in *pdfwrite*) echo x > "$out";; *"$first"*) echo 3;; *) echo 2;; esac', Outcome::PagesChanged])]
    public function test_a_doubtful_result_keeps_the_original(string $script, Outcome $expected): void
    {
        $source = PhotoPdf::save($this->file(), 1, 200);
        $fake = $this->file();
        file_put_contents($fake, "#!/bin/sh\n[ \"\$1\" = --version ] && exit 0\nfirst=$source\nfor a in \"\$@\"; do case \"\$a\" in -sOutputFile=*) out=\${a#-sOutputFile=};; esac; done\n$script\n");
        chmod($fake, 0755);
        $result = (new GhostscriptCompressor($fake, threshold: 0, timeout: 0.5))->compress($source, $target = $this->file());

        self::assertSame($expected, $result->outcome, $result->detail);
        self::assertFileDoesNotExist($target);
        self::assertSame($result->before, $result->after);
    }

    public function test_without_ghostscript_the_original_is_kept(): void
    {
        $source = PhotoPdf::save($this->file(), 1, 200);
        foreach ([new GhostscriptCompressor('/nowhere/gs', threshold: 0), new NullCompressor] as $compressor) {
            self::assertFalse($compressor->available());
            self::assertSame(Outcome::ToolMissing, $compressor->compress($source, $this->file())->outcome);
        }
    }

    public function test_unusual_file_names_are_only_names(): void
    {
        $source = PhotoPdf::save(sys_get_temp_dir()."/flipbook ) quit (مجلة %d ' ;.pdf", 2);
        $this->files[] = $source;

        self::assertSame(2, (new GhostscriptCompressor)->pageCount($source));
        self::assertTrue((new GhostscriptCompressor(threshold: 0))->compress($source, $this->file())->compressed());

        $this->expectException(InvalidArgumentException::class);
        (new GhostscriptCompressor(threshold: 0))->compress($source, '/tmp/%pipe%id');
    }

    public function test_page_one_is_drawn_as_the_cover(): void
    {
        $source = PhotoPdf::save($this->file(), 2);

        self::assertTrue((new GhostscriptCompressor)->renderCover($source, $cover = $this->file(), 100));
        self::assertSame([200, 200, IMAGETYPE_JPEG], array_slice((array) getimagesize($cover), 0, 3));

        file_put_contents($bad = $this->file(), 'not a pdf');
        self::assertFalse((new GhostscriptCompressor)->renderCover($bad, $none = $this->file()));
        self::assertFileDoesNotExist($none);
    }
}
