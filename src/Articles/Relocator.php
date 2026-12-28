<?php

declare(strict_types=1);

namespace FlipbookKit\Articles;

use FlipbookKit\Extraction\PlainText;
use FlipbookKit\Extraction\TextQuality;
use FlipbookKit\Models\Article;
use FlipbookKit\Models\Page;
use FlipbookKit\Models\Publication;
use Illuminate\Support\Collection;

/**
 * After a PDF was replaced, looks for the articles in the new one by the words
 * of their first page. Articles whose page is where it was are settled; for the
 * others there is a suggestion, which the publisher confirms.
 */
final class Relocator
{
    /** The share of a page's words, in groups of three, that must be found again. */
    private const SAME = 0.6;

    private const SIMILAR = 0.3;

    /** @return Collection<int, Article> those whose page numbers belong to another PDF than the one online */
    public function open(Publication $publication): Collection
    {
        return $publication->current_version_id === null ? new Collection
            : $publication->articles()->where('version_id', '!=', $publication->current_version_id)->get();
    }

    /** @return array<int, int|null> the suggested page of every article that is still open, or null when none is alike */
    public function suggest(Publication $publication): array
    {
        $articles = $this->open($publication);
        if ($articles->isEmpty()) {
            return [];
        }
        $wanted = [];
        foreach ($articles as $article) {
            $wanted[$article->id] = $this->groups($this->text($article->version_id, $article->first_page));
        }
        /** @var array<int, array{float, int}> $best the share, and the page */
        $best = [];
        foreach (Page::query()->where('version_id', $publication->current_version_id)->where('quality', TextQuality::Good->value)
            ->orderBy('number')->select(['number', 'text'])->cursor() as $page) {
            $groups = $this->groups($page->text);
            foreach ($articles as $article) {
                $share = $wanted[$article->id] === [] ? 0.0 : count(array_intersect_key($wanted[$article->id], $groups)) / count($wanted[$article->id]);
                $before = $best[$article->id] ?? [0.0, 0];
                $nearer = abs($page->number - $article->first_page) < abs($before[1] - $article->first_page);
                if ($share > $before[0] || ($share > 0 && $share === $before[0] && $nearer)) {
                    $best[$article->id] = [$share, $page->number];
                }
            }
        }
        $suggestions = [];
        foreach ($articles as $article) {
            [$share, $number] = $best[$article->id] ?? [0.0, 0];
            if ($share >= self::SAME && $number === $article->first_page && $article->last_page <= ($publication->currentVersion->page_count ?? PHP_INT_MAX)) {
                $article->forceFill(['version_id' => $publication->current_version_id])->save();
            } else {
                $suggestions[$article->id] = $share >= self::SIMILAR ? $number : null;
            }
        }

        return $suggestions;
    }

    private function text(int $version, int $number): string
    {
        return (string) Page::query()->where('version_id', $version)->where('number', $number)->where('quality', TextQuality::Good->value)->value('text');
    }

    /** @return array<string, true> every three words that follow each other */
    private function groups(string $text): array
    {
        $words = PlainText::words($text);
        $groups = [];
        for ($i = 0, $last = max(1, count($words) - 2); $i < $last && $words !== []; $i++) {
            $groups[implode(' ', array_slice($words, $i, 3))] = true;
        }

        return $groups;
    }
}
