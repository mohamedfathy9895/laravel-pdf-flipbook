<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

use FlipbookKit\Storage\Pictures;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Some pages of a publication, with an address of their own.
 *
 * @property int $id
 * @property int $publication_id
 * @property string $slug
 * @property string $title
 * @property string|null $section
 * @property string|null $author
 * @property string|null $excerpt written by the publisher
 * @property int $first_page
 * @property int $last_page
 * @property int|null $version_id the PDF that the page numbers belong to
 * @property array<int, array{int, int}>|null $places first and last page in other PDFs of the publication
 * @property string|null $image_disk
 * @property string|null $image_path
 * @property int|null $image_page the page that the picture shows, or null for another picture
 * @property string|null $share_path the same picture as 1200 x 630, for link previews
 * @property Publication $publication
 */
final class Article extends Model
{
    use HasAddress;

    protected $table = 'flipbook_articles';

    protected $fillable = ['slug', 'title', 'section', 'author', 'excerpt', 'first_page', 'last_page'];

    protected $hidden = ['image_disk', 'image_path', 'image_page', 'share_path', 'places'];

    protected $casts = ['publication_id' => 'integer', 'first_page' => 'integer', 'last_page' => 'integer', 'version_id' => 'integer', 'image_page' => 'integer', 'places' => 'array'];

    protected static function booted(): void
    {
        self::creating(static function (self $article): void {
            $article->last_page ??= $article->first_page;
            $article->version_id ??= $article->publication->current_version_id ?? $article->publication->latestVersion?->id;
        });
        self::deleted(static fn (self $article) => app(Pictures::class)->remove($article));
    }

    /** @return BelongsTo<Publication, $this> */
    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class);
    }

    /** The address for readers. */
    public function url(): string
    {
        return route('flipbook.article', [$this->publication->slug, $this->slug]);
    }

    /** Whether its picture shows a page that can be read only after sending the form of the publication. */
    public function pictureIsClosed(): bool
    {
        $free = $this->image_page === null ? null : $this->publication->leadForm?->freePages();

        return $free !== null && $this->image_page > $free;
    }

    /**
     * The address of its picture: "image.jpg", or "share.jpg" for link previews. Null when it has none.
     *
     * @param  bool  $closed  also gives pictures of closed pages, for publishers
     */
    public function pictureUrl(string $file = 'image.jpg', bool $closed = false): ?string
    {
        if (! $closed && $this->pictureIsClosed()) {
            return null;
        }
        $path = $file === 'share.jpg' ? $this->share_path ?? $this->image_path : $this->image_path;

        // Another address for another picture, because browsers and other sites keep them.
        return $path === null ? null : route('flipbook.articles.file', ['article' => $this->id, 'file' => $file, 'v' => substr(sha1($path), 0, 8)]);
    }

    protected function addressScope(): int
    {
        return $this->publication_id;
    }

    protected static function redirectColumn(): string
    {
        return 'article_id';
    }
}
