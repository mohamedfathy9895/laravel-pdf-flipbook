<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

use FlipbookKit\Extraction\PlainText;
use FlipbookKit\Extraction\TextQuality;
use FlipbookKit\Reading\WordMap;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Words of a page that somebody shared. Only the place of the words is taken
 * from the reader; the words themselves come from the text of the page.
 *
 * @property int $id
 * @property string $code
 * @property int $publication_id
 * @property int|null $article_id
 * @property int|null $version_id the PDF in which it was chosen, or null when that was deleted
 * @property int $page
 * @property int $first number of its first word on the page, from 0
 * @property int $last
 * @property string $text
 * @property array<int, array{int, int, int}|false>|null $places page, first and last word in other PDFs, or false
 * @property Publication $publication
 * @property Article|null $article
 */
final class Quote extends Model
{
    /** Longer passages are an article, not a quote. */
    public const WORDS = 100;

    protected $table = 'flipbook_quotes';

    protected $guarded = [];

    protected $casts = [
        'publication_id' => 'integer', 'article_id' => 'integer', 'version_id' => 'integer',
        'page' => 'integer', 'first' => 'integer', 'last' => 'integer', 'places' => 'array',
    ];

    /** The same quote every time, for the same words. Null when there are no such words. */
    public static function choose(Version $version, int $page, int $first, int $last): ?self
    {
        $found = $version->pages()->where('number', $page)->first();
        if ($found?->quality !== TextQuality::Good || $first < 0 || $last < $first || $last - $first >= self::WORDS) {
            return null;
        }
        $words = new WordMap($found);
        $text = $last < count($words->words) ? $words->text($first, $last) : '';
        if (PlainText::of($text) === '') {
            return null;
        }
        $article = $version->publication->articles()->where('first_page', '<=', $page)->where('last_page', '>=', $page)
            ->where(static fn ($query) => $query->whereNull('version_id')->orWhere('version_id', $version->id))->get()->last();
        for ($try = 1; ; $try++) {
            try {
                return self::query()->createOrFirst(['version_id' => $version->id, 'page' => $page, 'first' => $first, 'last' => $last], [
                    'code' => ShortLink::code(), 'publication_id' => $version->publication_id, 'article_id' => $article?->id, 'text' => $text,
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                if ($try === 5) {
                    throw $exception;
                }
            }
        }
    }

    /** @return BelongsTo<Publication, $this> */
    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class);
    }

    /** @return BelongsTo<Article, $this> */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    public function url(): string
    {
        return ($this->article?->setRelation('publication', $this->publication)->url() ?? $this->publication->url())."?quote=$this->code";
    }

    /**
     * Where its words are in a PDF of the publication. When the PDF was replaced
     * they are looked for once, and must be there without a change.
     *
     * @return array{page: int, marks: list<array{float, float, float, float}>}|null
     */
    public function placeIn(Version $version): ?array
    {
        $place = $version->id === $this->version_id ? [$this->page, $this->first, $this->last] : $this->places[$version->id] ?? null;
        if ($place === null) {
            $place = $this->look($version);
            // The browser of the publisher may still be sending the text.
            if ($place !== false || $version->text_source === 'server') {
                $this->forceFill(['places' => ($this->places ?? []) + [$version->id => $place]])->save();
            }
        }
        $page = $place === false ? null : $version->pages()->where('number', $place[0])->first();
        $words = $page === null ? null : new WordMap($page);

        return $words === null || $place[2] >= count($words->words) ? null
            : ['page' => $place[0], 'marks' => $words->marks(range($place[1], $place[2]))];
    }

    /** @return array{int, int, int}|false */
    private function look(Version $version): array|false
    {
        $wanted = PlainText::of($this->text);
        $pages = $version->pages()->where('quality', TextQuality::Good->value)->where('search', 'like', "%$wanted%")->get()
            ->sortBy(fn (Page $page): int => abs($page->number - $this->page));
        foreach ($pages as $page) {
            $words = new WordMap($page);
            $at = strpos(" $words->plain ", " $wanted ");
            if ($at !== false) {
                $numbers = $words->between($at, $at + strlen($wanted));

                return [$page->number, $numbers[0], $numbers[count($numbers) - 1]];
            }
        }

        return false;
    }
}
