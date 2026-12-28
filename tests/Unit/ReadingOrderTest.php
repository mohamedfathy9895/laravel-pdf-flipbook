<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Unit;

use FlipbookKit\Extraction\ArabicText;
use FlipbookKit\Extraction\ReadingOrder;
use FlipbookKit\Extraction\TextQuality;
use FlipbookKit\Extraction\Word;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ReadingOrderTest extends TestCase
{
    private static function word(string $text, float $x, float $y, float $width = 40): Word
    {
        return new Word($text, $x, $y, $x + $width, $y + 12);
    }

    /** @param list<Word> $words */
    private static function read(array $words): string
    {
        shuffle($words);

        return implode(' | ', array_map(
            static fn (array $line): string => implode(' ', array_map(static fn (Word $w): string => $w->text, $line)),
            (new ReadingOrder)->lines($words),
        ));
    }

    public function test_arabic_columns_are_read_from_the_right(): void
    {
        self::assertSame('عنوان | أول ثان | ثالث | رابع | خامس | سادس', self::read([
            self::word('عنوان', 60, 20, 480),
            self::word('أول', 500, 100), self::word('ثان', 455, 100), self::word('ثالث', 500, 120), self::word('رابع', 500, 140),
            self::word('خامس', 200, 100), self::word('سادس', 200, 120),
        ]));
    }

    public function test_latin_columns_are_read_from_the_left(): void
    {
        self::assertSame('one two | three | four | five', self::read([
            self::word('one', 50, 100), self::word('two', 95, 100), self::word('three', 50, 120),
            self::word('four', 350, 100), self::word('five', 350, 120),
        ]));
    }

    public function test_a_latin_phrase_inside_an_arabic_line_keeps_its_order(): void
    {
        self::assertSame('افتح Quick Start الآن', self::read([
            self::word('افتح', 300, 50), self::word('Quick', 210, 50), self::word('Start', 255, 50), self::word('الآن', 165, 50),
        ]));
    }

    public function test_pieces_of_one_arabic_line_are_read_from_the_right(): void
    {
        self::assertSame('يمين | وسط | يسار', self::read([
            self::word('يسار', 50, 50), self::word('وسط', 250, 50), self::word('يمين', 450, 50),
        ]));
    }

    public function test_an_empty_page_has_no_lines(): void
    {
        self::assertSame([], (new ReadingOrder)->lines([]));
    }

    #[TestWith(['ملاس', 'سالم'])]
    #[TestWith(['Windows', 'Windows'])]
    #[TestWith(['2026', '2026'])]
    #[TestWith(['2026ماع', 'عام2026'])]
    public function test_words_are_put_in_reading_order(string $drawn, string $expected): void
    {
        self::assertSame($expected, ArabicText::toReadingOrder($drawn));
    }

    public function test_text_quality(): void
    {
        self::assertSame(TextQuality::Good, TextQuality::of('نص سليم'));
        self::assertSame(TextQuality::None, TextQuality::of(" \u{202B}\u{202C}\n"));
        self::assertSame(TextQuality::Unreadable, TextQuality::of("\u{FFFD}سوكال"));
        self::assertSame(TextQuality::Unreadable, TextQuality::of("\u{E001}\u{E002}"));
        self::assertSame(TextQuality::Good, TextQuality::of(str_repeat('ا', 200)."\u{FFFD}"));
        self::assertSame(TextQuality::Good, TextQuality::of("\u{F0B7} نقطة أولى \u{F0B7} نقطة ثانية"), 'symbol bullets are harmless');
        self::assertFalse(TextQuality::Unreadable->searchable());
    }
}
