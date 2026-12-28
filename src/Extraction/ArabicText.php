<?php

declare(strict_types=1);

namespace FlipbookKit\Extraction;

final class ArabicText
{
    private const LETTERS = '\x{0621}-\x{064A}\x{0671}-\x{06D3}\x{FB50}-\x{FDFF}\x{FE80}-\x{FEFC}';

    public static function hasLetters(string $text): bool
    {
        return preg_match('~['.self::LETTERS.']~u', $text) === 1;
    }

    /**
     * Poppler's word boxes hold an Arabic word as drawn, left to right. This
     * puts it in reading order, leaving numbers and Latin text inside it alone.
     */
    public static function toReadingOrder(string $word): string
    {
        if (! self::hasLetters($word)) {
            return $word;
        }

        return (string) preg_replace_callback(
            '~[A-Za-z0-9\x{0660}-\x{0669}]+(?:[@._:/-][A-Za-z0-9\x{0660}-\x{0669}]+)*~u',
            static fn (array $m): string => self::reverse($m[0]),
            self::reverse($word),
        );
    }

    private static function reverse(string $text): string
    {
        return implode('', array_reverse(mb_str_split($text)));
    }
}
