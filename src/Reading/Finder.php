<?php

declare(strict_types=1);

namespace FlipbookKit\Reading;

use FlipbookKit\Extraction\ArabicText;
use FlipbookKit\Extraction\PlainText;
use FlipbookKit\Extraction\TextQuality;
use FlipbookKit\Models\Page;
use FlipbookKit\Models\Version;

/**
 * Finds words in a PDF. The database only picks the pages that may hold them,
 * in a way that every database understands; the words are compared here, so
 * that all of them give the same answer.
 */
final class Finder
{
    /** Pages in one answer. */
    public const MOST = 100;

    /** Words of a query; more add nothing. */
    private const WORDS = 12;

    /** Words shown on each side of the first one that was found. */
    private const AROUND = 8;

    /** Marked places on one page. */
    private const MARKS = 200;

    /** Joined to the word after them: and, so, with, as, for, the. */
    private const PREFIX = '(?:[وف]?[بكل]?(?:ال|ل)?)';

    /** Written without spaces, so a word may begin anywhere. */
    private const UNSPACED = '~[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]~u';

    /**
     * Pages where the words stand together come first, then those that hold all
     * of them, each in the order of the pages.
     *
     * @param  int|null  $last  the last page to look at; by default that of the PDF
     * @return array{total: int, results: list<array{page: int, snippet: list<array{string, bool}>, marks: list<array{float, float, float, float}>}>}
     */
    public function find(Version $version, string $query, ?int $last = null): array
    {
        $words = array_slice(PlainText::words($query), 0, self::WORDS);
        if ($words === []) {
            return ['total' => 0, 'results' => []];
        }
        $pages = Page::query()->where('version_id', $version->id)->where('quality', TextQuality::Good->value)
            ->when($last !== null, static fn ($query) => $query->where('number', '<=', $last));
        foreach (array_unique($words) as $word) {
            // Only letters and digits are left in it, so nothing has to be escaped.
            $pages->where('search', 'like', '%'.$this->stem($word).'%');
        }
        $whole = $this->pattern($words);
        $each = array_map(fn (string $word): string => $this->pattern([$word]), $words);
        $together = $apart = [];
        foreach ($pages->clone()->orderBy('number')->select(['id', 'number', 'search'])->cursor() as $page) {
            if (preg_match($whole, $page->search) === 1) {
                $together[] = $page->id;
            } elseif ($this->all($each, $page->search)) {
                $apart[] = $page->id;
            }
        }
        $found = array_slice([...$together, ...$apart], 0, self::MOST);
        $full = Page::query()->whereKey($found)->get()->keyBy('id');
        $results = [];
        foreach ($found as $i => $id) {
            // It may have been replaced in the meantime.
            $page = $full->get($id);
            $result = $page === null ? null : $this->describe($page, $i < count($together) ? [$whole] : $each);
            if ($result !== null) {
                $results[] = $result;
            }
        }

        return ['total' => count($together) + count($apart), 'results' => $results];
    }

    /** @param list<string> $patterns */
    private function all(array $patterns, string $text): bool
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text) !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $patterns
     * @return array{page: int, snippet: list<array{string, bool}>, marks: list<array{float, float, float, float}>}|null
     */
    private function describe(Page $page, array $patterns): ?array
    {
        $text = new WordMap($page);
        /** @var array<int, true> $marked numbers of words */
        $marked = [];
        $first = null;
        foreach ($patterns as $pattern) {
            preg_match_all($pattern, $text->plain, $matches, PREG_OFFSET_CAPTURE);
            foreach ($matches[0] as $n => [$match, $offset]) {
                $numbers = $text->between($offset, $offset + strlen($match));
                $first = $first === null ? $numbers[0] : min($first, $numbers[0]);
                $marked += array_fill_keys($numbers, true);
                if ($n >= self::MARKS) {
                    break;
                }
            }
        }
        if ($first === null) {
            return null;
        }
        ksort($marked);

        return [
            'page' => $page->number,
            'snippet' => $this->snippet($text, $first, $marked),
            'marks' => $text->marks(array_keys($marked)),
        ];
    }

    /**
     * @param  array<int, true>  $marked
     * @return list<array{string, bool}> pieces of text, and whether each was looked for
     */
    private function snippet(WordMap $text, int $first, array $marked): array
    {
        $from = max(0, $first - self::AROUND);
        $to = min(count($text->words) - 1, $first + self::AROUND * 2);
        $pieces = $from > 0 ? [['… ', false]] : [];
        for ($i = $from; $i <= $to; $i++) {
            $is = isset($marked[$i]);
            $last = array_key_last($pieces);
            // Something may take the place of a word that is not one, such as a whole line of a table.
            $word = mb_strimwidth($text->words[$i]->text, 0, 200, '…');
            if ($last !== null && $pieces[$last][1] === $is) {
                $pieces[$last][0] .= ($i === $from ? '' : ' ').$word;
            } else {
                $pieces[] = [($i === $from || $last === null ? '' : ' ').$word, $is];
            }
        }
        if ($to < count($text->words) - 1) {
            $pieces[] = [' …', false];
        }

        return $pieces;
    }

    /**
     * Matches words that follow each other: the last one, or a single one, may
     * be the beginning of a longer word.
     *
     * @param  list<string>  $words
     */
    private function pattern(array $words): string
    {
        $parts = [];
        $last = count($words) - 1;
        foreach ($words as $i => $word) {
            $long = mb_strlen($word) >= 3;
            $start = $long && ArabicText::hasLetters($word) ? self::PREFIX : '';
            $anywhere = preg_match(self::UNSPACED, $word) === 1;
            $parts[] = ($anywhere ? '[^ ]*' : $start).$this->stem($word)
                .($anywhere || ($i === $last && mb_strlen($word) >= 2) ? '[^ ]*' : '');
        }

        return '~(?<![^ ])'.implode(' ', $parts).'(?![^ ])~u';
    }

    /** Without the Arabic "the", which changes when a letter is joined before it. */
    private function stem(string $word): string
    {
        return str_starts_with($word, 'ال') && mb_strlen($word) >= 5 ? mb_substr($word, 2) : $word;
    }
}
