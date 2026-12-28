<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Compression\Compressor;
use FlipbookKit\Compression\GhostscriptCompressor;
use FlipbookKit\Compression\NullCompressor;
use FlipbookKit\Limits\PdfInspector;
use FlipbookKit\Limits\PdfRejected;
use FlipbookKit\Limits\Rejection;
use FlipbookKit\Tests\Support\PdfBuilder;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\Process;

final class LimitsTest extends TestCase
{
    /** Page counts need a real tool: Poppler alone, then Ghostscript alone. */
    #[TestWith(['flipbook.ghostscript.binary'])]
    #[TestWith(['flipbook.poppler.pdfinfo'])]
    public function test_a_good_pdf_is_accepted_and_its_pages_counted(string $missing): void
    {
        $this->needTools();
        config([$missing => '']);

        self::assertSame(3, $this->inspect($this->pdf(3)));
    }

    public function test_without_tools_the_page_count_is_unknown(): void
    {
        config(['flipbook.ghostscript.binary' => '', 'flipbook.poppler.pdfinfo' => '']);
        self::assertNull($this->inspect($this->pdf(3)));

        config(['flipbook.ghostscript.binary' => 'no-such-gs', 'flipbook.poppler.pdfinfo' => 'no-such-pdfinfo']);
        self::assertNull($this->inspect($this->pdf(3)));
    }

    public function test_the_page_limit_is_inclusive(): void
    {
        $this->needTools();
        config(['flipbook.limits.max_pages' => 3]);

        self::assertSame(3, $this->inspect($this->pdf(3)));
        $rejected = $this->rejected($this->pdf(4));
        self::assertSame(Rejection::TooManyPages, $rejected->reason);
        self::assertSame('The PDF has 4 pages. The limit on this site is 3.', $rejected->userMessage());
    }

    public function test_the_size_limit_is_inclusive(): void
    {
        config(['flipbook.limits.max_megabytes' => 1]);
        $pdf = $this->pdf(1);
        // Padding goes before the object index is looked up, so the file stays valid.
        $content = (string) file_get_contents($pdf);
        $pad = 1024 * 1024 - strlen($content);
        $at = (int) strrpos($content, 'startxref');
        $exact = substr($content, 0, $at).str_repeat("\n", $pad).substr($content, $at);

        file_put_contents($pdf, $exact);
        $this->inspect($pdf);
        file_put_contents($pdf, $exact."\n");
        $rejected = $this->rejected($pdf);
        self::assertSame(Rejection::TooLarge, $rejected->reason);
        self::assertStringContainsString('1 MB', $rejected->userMessage());
    }

    #[TestWith(['', Rejection::Empty])]
    #[TestWith(['<html>not a pdf</html>', Rejection::NotAPdf])]
    #[TestWith(["\x89PNG\r\n\x1a\n", Rejection::NotAPdf])]
    #[TestWith(["%PDF-1.7\n<script>alert(1)</script>", Rejection::Damaged])]
    public function test_files_that_only_look_like_a_pdf_are_refused(string $content, Rejection $reason): void
    {
        file_put_contents($file = $this->file(), $content);

        self::assertSame($reason, $this->rejected($file)->reason);
    }

    public function test_a_pdf_cut_short_is_refused(): void
    {
        $pdf = $this->pdf(3);
        file_put_contents($pdf, substr((string) file_get_contents($pdf), 0, -200));

        self::assertSame(Rejection::Damaged, $this->rejected($pdf)->reason);
    }

    #[TestWith([['-sUserPassword=open', '-sOwnerPassword=edit']])]
    #[TestWith([['-sOwnerPassword=edit', '-dPermissions=-3904']])]
    public function test_a_pdf_protected_by_ghostscript_is_refused(array $options): void
    {
        $this->needTools();
        $target = $this->file();
        (new Process(['gs', '-q', '-sDEVICE=pdfwrite', '-dNOPAUSE', '-dBATCH', '-dEncryptionR=3', '-dKeyLength=128', ...$options, "-sOutputFile=$target", $this->pdf(1)]))->mustRun();

        self::assertSame(Rejection::Encrypted, $this->rejected($target)->reason);
    }

    public function test_every_reason_has_a_message_in_each_language(): void
    {
        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            foreach (Rejection::cases() as $reason) {
                $message = (new PdfRejected($reason, ['megabytes' => 5, 'pages' => 9, 'limit' => 7]))->userMessage();
                self::assertStringNotContainsString('flipbook::', $message);
                self::assertDoesNotMatchRegularExpression('~:[a-z]~', $message);
                self::assertSame($locale === 'ar', preg_match('~\p{Arabic}~u', $message) === 1);
            }
        }
    }

    public function test_an_empty_setting_turns_compression_off(): void
    {
        self::assertInstanceOf(GhostscriptCompressor::class, app(Compressor::class));
        config(['flipbook.ghostscript.binary' => '']);
        self::assertInstanceOf(NullCompressor::class, app(Compressor::class));
    }

    private function inspect(string $path): ?int
    {
        return app(PdfInspector::class)->inspect($path);
    }

    private function rejected(string $path): PdfRejected
    {
        try {
            $this->inspect($path);
        } catch (PdfRejected $e) {
            return $e;
        }
        self::fail('The file should have been refused.');
    }

    private function pdf(int $pages): string
    {
        $pdf = new PdfBuilder;
        for ($i = 0; $i < $pages; $i++) {
            $pdf->page([[50, 700, 'a']]);
        }

        return $pdf->save($this->file());
    }

    private function needTools(): void
    {
        foreach (['pdfinfo' => '-v', 'gs' => '--version'] as $tool => $option) {
            $process = new Process([$tool, $option]);
            $process->run();
            if (! $process->isSuccessful()) {
                getenv('FLIPBOOK_REQUIRE_TOOLS') ? self::fail("$tool is missing.") : self::markTestSkipped("$tool is not installed.");
            }
        }
    }
}
