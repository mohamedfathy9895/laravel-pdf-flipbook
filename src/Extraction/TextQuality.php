<?php

declare(strict_types=1);

namespace FlipbookKit\Extraction;

/** Whether the text of a page can be trusted for search and quotes. */
enum TextQuality: string
{
    case Good = 'good';

    /** No text at all: a scan, a photo or a blank page. */
    case None = 'none';

    /** The font does not say which letters its shapes stand for. */
    case Unreadable = 'unreadable';

    /** Above this share of unknown characters, a page is unreadable. */
    public const MAX_UNKNOWN = 0.01;

    public static function of(string $text): self
    {
        // Bullets from symbol fonts stand alone; they say nothing about the letters.
        $text = (string) preg_replace('~(?<!\S)\p{Co}(?!\S)~u', '', $text);
        $text = (string) preg_replace('~[\s\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]~u', '', $text);
        $length = mb_strlen($text);
        if ($length === 0) {
            return self::None;
        }
        $unknown = preg_match_all('~[\x{FFFD}\p{Co}\p{Cc}\p{Cn}]~u', $text);

        return $unknown / $length > self::MAX_UNKNOWN ? self::Unreadable : self::Good;
    }

    public function searchable(): bool
    {
        return $this === self::Good;
    }
}
