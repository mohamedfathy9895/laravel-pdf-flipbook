<?php

declare(strict_types=1);

namespace FlipbookKit\Extraction;

use Normalizer;

/** Text reduced to what counts when it is compared or searched, the same on every database. */
final class PlainText
{
    /** Letters that people write in more than one way, and digits of three kinds. */
    private const SAME = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ئ' => 'ي', 'ی' => 'ي', 'ؤ' => 'و', 'ة' => 'ه', 'ک' => 'ك',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe', 'ø' => 'o', 'ł' => 'l', 'đ' => 'd', 'ı' => 'i',
    ];

    /** Words of letters and digits with one space between them: no accents, vowel marks, capitals or signs. */
    public static function of(string $text): string
    {
        $text = mb_strtolower(self::normal($text, 'KD'));
        // Accents and vowel marks, the Arabic stretching line, and marks that nobody sees.
        $text = (string) preg_replace('~[\p{Mn}\x{0640}\x{00AD}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]+~u', '', $text);
        $text = strtr(self::normal($text, 'C'), self::SAME);

        return trim((string) preg_replace('~[^\p{L}\p{N}\p{Mc}]+~u', ' ', $text));
    }

    /** @return list<string> */
    public static function words(string $text): array
    {
        $text = self::of($text);

        return $text === '' ? [] : explode(' ', $text);
    }

    private static function normal(string $text, string $form): string
    {
        // Laravel brings a replacement for the PHP extension.
        return (string) (Normalizer::normalize(mb_scrub($text), $form === 'KD' ? Normalizer::FORM_KD : Normalizer::FORM_C) ?: $text);
    }
}
