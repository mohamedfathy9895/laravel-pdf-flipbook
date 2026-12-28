<?php

declare(strict_types=1);

namespace FlipbookKit\Reading;

use FlipbookKit\Extraction\Word;
use FlipbookKit\Models\Page;

/** Puts the lines of a page together again, for reading its text without its layout. */
final class Paragraphs
{
    /** Letters this much taller than most on the page belong to a heading. */
    private const LARGE = 1.25;

    /** @return list<array{string, string}> "heading" or "text", and the words */
    public static function of(Page $page): array
    {
        $lines = array_values(array_filter($page->words(), static fn (array $line): bool => $line !== []));
        if ($lines === []) {
            return [];
        }
        $usual = self::median(array_merge(...array_map(static fn (array $line): array => array_fill(0, count($line), self::height($line)), $lines)));
        $steps = [];
        foreach ($lines as $i => $line) {
            $step = $i === 0 ? 0 : self::top($line) - self::top($lines[$i - 1]);
            if ($step > $usual * 0.6 && $step < $usual * 4) {
                $steps[] = $step;
            }
        }
        $step = $steps === [] ? $usual * 1.4 : self::median($steps);

        $parts = [];
        $before = null;
        foreach ($lines as $line) {
            $kind = self::height($line) >= $usual * self::LARGE ? 'heading' : 'text';
            $text = implode(' ', array_map(static fn (Word $word): string => $word->text, $line));
            $last = array_key_last($parts);
            if ($before === null || $last === null || $parts[$last][0] !== $kind || self::apart($before, $line, $kind === 'heading' ? self::height($line) * 1.6 : $step, $parts[$last][1])) {
                $parts[] = [$kind, $text];
            } elseif (preg_match('~\p{Ll}[-\x{00AD}]$~u', $parts[$last][1]) === 1 && preg_match('~^\p{Ll}~u', $text) === 1) {
                // A word that was cut at the end of the line.
                $parts[$last][1] = mb_substr($parts[$last][1], 0, -1).$text;
            } else {
                $parts[$last][1] .= ' '.$text;
            }
            $before = $line;
        }

        return $parts;
    }

    /**
     * @param  non-empty-list<Word>  $before
     * @param  non-empty-list<Word>  $line
     */
    private static function apart(array $before, array $line, float $step, string $text): bool
    {
        $down = self::top($line) - self::top($before);
        $ended = preg_match('~[.!?؟:…۔。]["»”’)\]]*$~u', $text) === 1;
        if ($down < -$step) {
            // At the top of the next column a sentence may go on.
            return $ended;
        }
        if ($down > $step * 1.4) {
            return true;
        }
        // The last line of a paragraph is often shorter than the one after it.
        $width = static fn (array $words): float => max(array_map(static fn (Word $w): float => $w->right, $words)) - min(array_map(static fn (Word $w): float => $w->left, $words));

        return $ended && $down > $step * 0.5 && $width($before) < $width($line) * 0.85;
    }

    /** @param non-empty-list<Word> $line */
    private static function height(array $line): float
    {
        return self::median(array_map(static fn (Word $word): float => $word->height(), $line));
    }

    /** @param non-empty-list<Word> $line */
    private static function top(array $line): float
    {
        return self::median(array_map(static fn (Word $word): float => $word->middle(), $line));
    }

    /** @param non-empty-list<float> $values */
    private static function median(array $values): float
    {
        sort($values);

        return $values[intdiv(count($values), 2)];
    }
}
