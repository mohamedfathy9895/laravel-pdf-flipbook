<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * A short address that leads to a publication, an article or a page, and never
 * to another site. It holds what it leads to, not an address, so it goes on
 * working when names or the PDF change.
 *
 * @property int $id
 * @property string $code
 * @property string $target tells links of a publication apart: see to()
 * @property int $publication_id
 * @property int|null $article_id null also after the article was deleted
 * @property int|null $page
 * @property int|null $quote_id
 * @property Publication $publication
 * @property Article|null $article
 * @property Quote|null $quote
 */
final class ShortLink extends Model
{
    /** Without characters that look alike. Small letters only, as databases may not tell them from large ones. */
    private const LETTERS = '23456789abcdefghjkmnpqrstuvwxyz';

    private const LENGTH = 7;

    protected $table = 'flipbook_short_links';

    protected $guarded = [];

    protected $casts = ['publication_id' => 'integer', 'article_id' => 'integer', 'page' => 'integer', 'quote_id' => 'integer'];

    /** The same link every time, for the same place. */
    public static function to(Publication $publication, ?Article $article = null, ?int $page = null, ?Quote $quote = null): self
    {
        $target = implode('/', array_filter([$article === null ? null : "a$article->id", $page === null ? null : "p$page", $quote === null ? null : "q$quote->id"])) ?: 'all';
        for ($try = 1; ; $try++) {
            try {
                return self::query()->createOrFirst(['publication_id' => $publication->id, 'target' => $target], [
                    'code' => self::code(), 'article_id' => $article?->id, 'page' => $page, 'quote_id' => $quote?->id,
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                // Another place has this code.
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

    /** @return BelongsTo<Quote, $this> */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function url(): string
    {
        return route('flipbook.short', $this->code);
    }

    /** Where it leads today. */
    public function target(): string
    {
        if ($this->quote !== null) {
            return $this->quote->setRelation('publication', $this->publication)->url();
        }
        $url = $this->article?->setRelation('publication', $this->publication)->url() ?? $this->publication->url();

        return $this->page === null ? $url : "$url?page=$this->page";
    }

    /** Hard to guess, and easy to copy by hand. */
    public static function code(): string
    {
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
        }

        return $code;
    }
}
