<?php

declare(strict_types=1);

namespace FlipbookKit\Reading;

use FlipbookKit\Extraction\PlainText;
use FlipbookKit\Extraction\Word;
use FlipbookKit\Models\Page;

/** The words of a page, numbered in reading order, and the way from plain text back to them. */
final class WordMap
{
    /** @var list<Word> */
    public readonly array $words;

    /** The same text as in the column "search". */
    public readonly string $plain;

    /** @var list<int> the line of each word */
    private array $lines = [];

    /** @var array<int, int> where a plain word begins, in bytes => the number of its word */
    private array $starts = [];

    public function __construct(private readonly Page $page)
    {
        $words = [];
        $plain = '';
        foreach ($page->words() as $line => $row) {
            foreach ($row as $word) {
                foreach (PlainText::words($word->text) as $part) {
                    $plain .= $plain === '' ? '' : ' ';
                    $this->starts[strlen($plain)] = count($words);
                    $plain .= $part;
                }
                $words[] = $word;
                $this->lines[] = $line;
            }
        }
        $this->words = $words;
        $this->plain = $plain;
    }

    /** @return list<int> the numbers of the words that hold these bytes of the plain text, at least one */
    public function between(int $from, int $to): array
    {
        $numbers = [];
        foreach ($this->starts as $start => $number) {
            if ($start >= $to) {
                break;
            }
            if ($start >= $from) {
                $numbers[$number] = $number;
            }
        }

        return array_values($numbers);
    }

    /** Between two words, both included, as somebody would copy it. */
    public function text(int $first, int $last): string
    {
        $text = '';
        for ($i = $first; $i <= $last; $i++) {
            $text .= ($text === '' ? '' : ' ').$this->words[$i]->text;
        }

        return $text;
    }

    /**
     * Boxes around words: left, top, width and height as shares of the page.
     * Words of a line that follow each other get one box.
     *
     * @param  list<int>  $numbers in ascending order
     * @return list<array{float, float, float, float}>
     */
    public function marks(array $numbers): array
    {
        $boxes = [];
        $before = null;
        foreach ($numbers as $number) {
            $word = $this->words[$number];
            $box = [$word->left, $word->top, $word->right, $word->bottom];
            if ($before !== null && $number === $before + 1 && $this->lines[$number] === $this->lines[$before]) {
                $last = array_pop($boxes);
                $box = [min($last[0], $box[0]), min($last[1], $box[1]), max($last[2], $box[2]), max($last[3], $box[3])];
            }
            $boxes[] = $box;
            $before = $number;
        }

        return array_map($this->share(...), $boxes);
    }

    /** @return list<list<array{string, float, float, float, float}>> each line, with the place of its words as in marks() */
    public function places(): array
    {
        $lines = [];
        foreach ($this->words as $number => $word) {
            $lines[$this->lines[$number]][] = [$word->text, ...$this->share([$word->left, $word->top, $word->right, $word->bottom])];
        }

        return array_values($lines);
    }

    /**
     * @param  array{float, float, float, float}  $box
     * @return array{float, float, float, float}
     */
    private function share(array $box): array
    {
        [$width, $height] = [max($this->page->width, 1), max($this->page->height, 1)];

        return [round($box[0] / $width, 5), round($box[1] / $height, 5), round(($box[2] - $box[0]) / $width, 5), round(($box[3] - $box[1]) / $height, 5)];
    }
}
