<?php

declare(strict_types=1);

namespace FlipbookKit\Extraction;

/** Puts the words of a page into lines, and the lines into reading order. */
final class ReadingOrder
{
    /** Narrowest gap, in points, taken as the space between two columns. */
    private const GUTTER = 8.0;

    /**
     * @param  list<Word>  $words
     * @return list<list<Word>> lines in reading order, each in reading order
     */
    public function lines(array $words): array
    {
        $lines = $this->group($words);
        $arabic = count(array_filter($words, static fn (Word $w): bool => $w->hasArabic()));
        $latin = count(array_filter($words, static fn (Word $w): bool => preg_match('~[A-Za-z]~', $w->text) === 1));

        return array_map($this->arrange(...), $this->cut($lines, $arabic >= $latin && $arabic > 0));
    }

    /**
     * Words on one baseline, split where a wide gap separates columns or cells.
     *
     * @param  list<Word>  $words
     * @return list<list<Word>>
     */
    private function group(array $words): array
    {
        usort($words, static fn (Word $a, Word $b): int => $a->middle() <=> $b->middle());
        $rows = [];
        foreach ($words as $word) {
            foreach ($rows as $i => $row) {
                if (abs($word->middle() - $row[0]->middle()) < 0.35 * max($word->height(), $row[0]->height())) {
                    $rows[$i][] = $word;
                    continue 2;
                }
            }
            $rows[] = [$word];
        }

        $lines = [];
        foreach ($rows as $row) {
            usort($row, static fn (Word $a, Word $b): int => $a->left <=> $b->left);
            $line = [array_shift($row)];
            $end = $line[0]->right;
            foreach ($row as $word) {
                if ($word->left - $end > $word->height()) {
                    $lines[] = $line;
                    $line = [];
                }
                $line[] = $word;
                $end = max($line === [$word] ? $word->right : $end, $word->right);
            }
            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * @param  list<Word>  $line
     * @return list<Word>
     */
    private function arrange(array $line): array
    {
        if (array_filter($line, static fn (Word $w): bool => $w->hasArabic()) === []) {
            usort($line, static fn (Word $a, Word $b): int => $a->left <=> $b->left);

            return $line;
        }

        usort($line, static fn (Word $a, Word $b): int => $b->right <=> $a->right);
        $out = $run = [];
        foreach ($line as $word) {
            if (preg_match('~[A-Za-z]~', $word->text) && ! $word->hasArabic()) {
                array_unshift($run, $word);       // neighbouring Latin words read left to right
            } else {
                array_push($out, ...$run, ...[$word]);
                $run = [];
            }
        }

        return [...$out, ...$run];
    }

    /**
     * Splits the page at the widest gap again and again: between columns when
     * a gap runs the full height, otherwise between blocks. A table standing alone
     * is therefore read column by column.
     *
     * @param  list<list<Word>>  $lines
     * @return list<list<Word>>
     */
    private function cut(array $lines, bool $rightToLeft): array
    {
        if (count($lines) < 2) {
            return $lines;
        }
        // Full columns first, then blocks; last, pieces side by side on one line.
        foreach ([[true, 2], [false, 1], [true, 1]] as [$columns, $least]) {
            [$gap, $at] = $this->widestGap($lines, $columns);
            if ($gap <= ($columns && $least > 1 ? self::GUTTER : 0.0)) {
                continue;
            }
            $before = $after = [];
            foreach ($lines as $line) {
                if ($this->span($line, $columns)[1] <= $at) {
                    $before[] = $line;
                } else {
                    $after[] = $line;
                }
            }
            if (min(count($before), count($after)) < $least) {
                continue;
            }
            [$first, $second] = $columns && $rightToLeft ? [$after, $before] : [$before, $after];

            return [...$this->cut($first, $rightToLeft), ...$this->cut($second, $rightToLeft)];
        }
        usort($lines, fn (array $a, array $b): int => $this->span($a, false)[0] <=> $this->span($b, false)[0]);

        return $lines;
    }

    /**
     * @param  list<list<Word>>  $lines
     * @return array{float, float} the gap's size and its middle
     */
    private function widestGap(array $lines, bool $columns): array
    {
        $spans = array_map(fn (array $line): array => $this->span($line, $columns), $lines);
        sort($spans);
        $end = $spans[0][1];
        $widest = [0.0, 0.0];
        foreach ($spans as [$from, $to]) {
            if ($from - $end > $widest[0]) {
                $widest = [$from - $end, ($from + $end) / 2];
            }
            $end = max($end, $to);
        }

        return $widest;
    }

    /**
     * @param  list<Word>  $line
     * @return array{float, float}
     */
    private function span(array $line, bool $horizontal): array
    {
        return $horizontal
            ? [min(array_map(static fn (Word $w): float => $w->left, $line)), max(array_map(static fn (Word $w): float => $w->right, $line))]
            : [min(array_map(static fn (Word $w): float => $w->top, $line)), max(array_map(static fn (Word $w): float => $w->bottom, $line))];
    }
}
