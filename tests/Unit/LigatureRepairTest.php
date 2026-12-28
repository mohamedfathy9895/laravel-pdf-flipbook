<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Unit;

use FlipbookKit\Extraction\LigatureRepair;
use FlipbookKit\Extraction\PdfObjectReader;
use FlipbookKit\Extraction\PdfReadException;
use FlipbookKit\Tests\Support\PdfBuilder;
use FlipbookKit\Tests\Support\TemporaryFiles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class LigatureRepairTest extends TestCase
{
    use TemporaryFiles;

    /** @return iterable<string, array{string, string, int}> */
    public static function maps(): iterable
    {
        yield 'joined letters are reversed' => ["beginbfchar\n<01> <06440645>\nendbfchar", "beginbfchar\n<01> <06450644>\nendbfchar", 1];
        yield 'single letters stay' => ["beginbfchar\n<01> <0644>\nendbfchar", "beginbfchar\n<01> <0644>\nendbfchar", 0];
        yield 'Latin ligatures stay' => ["beginbfchar\n<01> <00660069>\nendbfchar", "beginbfchar\n<01> <00660069>\nendbfchar", 0];
        yield 'mixed Arabic and Latin stays' => ["beginbfchar\n<01> <06440041>\nendbfchar", "beginbfchar\n<01> <06440041>\nendbfchar", 0];
        yield 'letters outside a map block stay' => ['<01> <06440645>', '<01> <06440645>', 0];
        yield 'a list of ranges' => ["beginbfrange\n<01> <02> [<06440645> <0641>]\nendbfrange", "beginbfrange\n<01> <02> [<06450644> <0641>]\nendbfrange", 1];
        yield 'a counting range is written out' => ["beginbfrange\n<01> <02> <06440645>\nendbfrange", "beginbfrange\n<01> <02> [<06450644> <06460644>]\nendbfrange", 2];
        yield 'a range of single letters stays' => ["beginbfrange\n<01> <05> <0641>\nendbfrange", "beginbfrange\n<01> <05> <0641>\nendbfrange", 0];
    }

    #[DataProvider('maps')]
    public function test_only_joined_right_to_left_letters_are_reversed(string $map, string $expected, int $changes): void
    {
        $count = 0;
        self::assertSame($expected, (new LigatureRepair)->reverseLetters($map, $count));
        self::assertSame($changes, $count);
    }

    #[TestWith(['/ActualText <FEFF0634064A>', '/ActualText <FEFF064A0634>', 1])]
    #[TestWith(['/ActualText<feff0634064a>', '/ActualText<feff064A0634>', 1])]
    #[TestWith(['/ActualText <FEFF0634>', '/ActualText <FEFF0634>', 0])]
    #[TestWith(['/ActualText <FEFF00660069>', '/ActualText <FEFF00660069>', 0])]
    #[TestWith(['<0634064A> Tj', '<0634064A> Tj', 0])]
    public function test_letters_stated_on_the_page_are_reversed(string $content, string $expected, int $changes): void
    {
        $count = 0;
        self::assertSame($expected, (new LigatureRepair)->reverseActualText($content, $count));
        self::assertSame($changes, $count);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_the_copy_is_the_original_with_an_update_appended(bool $xrefStream): void
    {
        $source = (new PdfBuilder(['a' => 'ا', 'm' => 'لم']))->page([[50, 700, 'ma']])->save($this->file(), $xrefStream);
        $original = (string) file_get_contents($source);
        $target = $this->file();

        self::assertSame(1, (new LigatureRepair)->repair($source, $target));
        self::assertSame($original, file_get_contents($source), 'the original must not change');
        self::assertStringStartsWith($original, (string) file_get_contents($target));

        $copy = new PdfObjectReader($target);
        self::assertSame($xrefStream, $copy->usesXrefStream());
        self::assertStringContainsString('<6D> <06450644>', (string) $copy->smallStream(4, 100_000));
    }

    public function test_no_copy_is_written_when_nothing_needs_repair(): void
    {
        $source = (new PdfBuilder(['a' => 'ا']))->page([[50, 700, 'a']])->save($this->file());
        $target = $this->file();

        self::assertSame(0, (new LigatureRepair)->repair($source, $target));
        self::assertFileDoesNotExist($target);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_encrypted_pdfs_are_refused(bool $xrefStream): void
    {
        $source = (new PdfBuilder(['m' => 'لم']))->page([[50, 700, 'm']])->save($this->file(), $xrefStream, '/Encrypt 9 0 R');

        $this->expectException(PdfReadException::class);
        $this->expectExceptionMessage('encrypted');
        (new LigatureRepair)->repair($source, $this->file());
    }

    #[TestWith([''])]
    #[TestWith(['not a pdf'])]
    #[TestWith(["%PDF-1.4\nstartxref\n999999\n%%EOF"])]
    #[TestWith(["%PDF-1.4\nxref\n0 5\nnonsense\ntrailer\n<< >>\nstartxref\n9\n%%EOF"])]
    #[TestWith(["%PDF-1.4\nxref\n0 99999999999\nstartxref\n9\n%%EOF"])]
    public function test_damaged_files_are_refused(string $content): void
    {
        file_put_contents($source = $this->file(), $content);

        $this->expectException(PdfReadException::class);
        (new LigatureRepair)->repair($source, $this->file());
    }

    public function test_an_index_that_points_to_itself_ends(): void
    {
        $source = (new PdfBuilder(['a' => 'ا']))->page([[50, 700, 'a']])->save($this->file());
        $at = (new PdfObjectReader($source))->startXref();
        file_put_contents($source, str_replace('/Root 1 0 R', "/Root 1 0 R /Prev $at", (string) file_get_contents($source)));

        self::assertSame(0, (new LigatureRepair)->repair($source, $this->file()));
    }
}
