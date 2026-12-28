<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Unit;

use FlipbookKit\Extraction\PlainText;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PlainTextTest extends TestCase
{
    #[TestWith(['Café — “Über” Straße, No. 5!', 'cafe uber strasse no 5'])]
    #[TestWith(['أَوَّلًا، إلى الآنَ', 'اولا الي الان'])]
    #[TestWith(['مـــدرسةٌ ومسؤول', 'مدرسه ومسوول'])]
    #[TestWith(['ﻻ ﷲ', 'لا الله'])]
    #[TestWith(['٢٠٢٧ ۱۲', '2027 12'])]
    #[TestWith(["ﬁne\u{00AD}print x\u{200F}y", 'fineprint xy'])]
    #[TestWith(["\0 \xFF ...", ''])]
    #[TestWith(['日本語 Ελλάδα', '日本語 ελλαδα'])]
    public function test_only_what_counts_is_left(string $text, string $expected): void
    {
        self::assertSame($expected, PlainText::of($text));
        self::assertSame($expected, PlainText::of($expected));
        self::assertSame($expected === '' ? [] : explode(' ', $expected), PlainText::words($text));
    }
}
