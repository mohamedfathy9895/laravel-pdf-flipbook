<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

use FlipbookKit\Compression\Outcome;
use FlipbookKit\Extraction\TextQuality;
use FlipbookKit\Processing\Step;
use FlipbookKit\Storage\VersionFiles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One uploaded PDF of a publication, with the files made from it.
 *
 * @property int $id
 * @property int $publication_id
 * @property int $number
 * @property VersionStatus $status
 * @property string $disk
 * @property string $original_path
 * @property int $original_bytes
 * @property string|null $web_path the compressed copy, when there is one
 * @property int|null $web_bytes
 * @property string|null $cover_path
 * @property string|null $share_path the 1200 x 630 image for link previews
 * @property int|null $page_count null when no tool could tell
 * @property string|null $text_source "server", "browser", or null when there is no text
 * @property Outcome|null $compression
 * @property Step|null $step the step to run next, or the one that failed
 * @property int $progress 0 to 100
 * @property int $attempts times the current step was started
 * @property string|null $claim
 * @property int|null $claimed_until
 * @property string|null $error_code
 * @property array<string, int|string>|null $error_details values for the message
 * @property string|null $error_log technical detail, for administrators only
 * @property string|null $preview_path a PDF of the pages that can be read before a form is sent
 * @property int|null $preview_pages how many it holds
 * @property int|null $preview_bytes
 * @property int|null $preview_tried how many were wanted when it was last tried, and how often
 * @property int $preview_tries
 * @property int|null $online_at when readers first got it, in Unix seconds
 */
final class Version extends Model
{
    protected $table = 'flipbook_versions';

    protected $fillable = [
        'number', 'status', 'disk', 'original_path', 'original_bytes', 'web_path', 'web_bytes', 'cover_path', 'page_count',
    ];

    protected $hidden = ['claim', 'claimed_until', 'error_log'];

    protected $attributes = ['status' => 'pending', 'step' => 'check', 'progress' => 0, 'attempts' => 0, 'preview_tries' => 0];

    protected $casts = [
        'number' => 'integer', 'status' => VersionStatus::class, 'original_bytes' => 'integer',
        'web_bytes' => 'integer', 'page_count' => 'integer', 'compression' => Outcome::class,
        'step' => Step::class, 'progress' => 'integer', 'attempts' => 'integer', 'claimed_until' => 'integer', 'online_at' => 'integer',
        'preview_pages' => 'integer', 'preview_bytes' => 'integer', 'preview_tried' => 'integer', 'preview_tries' => 'integer',
        'error_details' => 'array',
    ];

    protected static function booted(): void
    {
        // One by one, because the database would leave their files behind.
        self::deleting(static fn (self $version) => $version->hotspots()->get()->each->delete());
        self::deleted(static fn (self $version) => app(VersionFiles::class)->remove($version));
    }

    /** @return BelongsTo<Publication, $this> */
    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class);
    }

    /** @return HasMany<Page, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(Page::class)->orderBy('number');
    }

    /** @return HasMany<Hotspot, $this> */
    public function hotspots(): HasMany
    {
        return $this->hasMany(Hotspot::class)->orderBy('page')->orderBy('y')->orderBy('id');
    }

    /**
     * Width and height of every page as it is seen, in points. Null when some
     * are not known.
     *
     * @return list<array{float, float}>|null
     */
    public function pageSizes(): ?array
    {
        $sizes = $this->pages()->toBase()->get(['width', 'height'])
            ->map(static fn (object $page): array => [(float) $page->width, (float) $page->height])->all();

        return $sizes !== [] && count($sizes) === $this->page_count ? $sizes : null;
    }

    /** What the publisher should know about its text, or null. Says nothing before the text is there. */
    public function textNotice(): ?string
    {
        if ($this->text_source === null) {
            return null;
        }
        $without = $this->pages()->where('quality', '!=', TextQuality::Good->value)->pluck('number');

        return match (true) {
            $without->isEmpty() => null,
            $without->count() >= $this->page_count => (string) __('flipbook::pages.pdf.no_text'),
            default => (string) __('flipbook::pages.pdf.some_text', ['count' => $without->count(), 'page' => $without->first()]),
        };
    }

    /** Why processing failed, for the publisher, in the language of the application. */
    public function errorMessage(): ?string
    {
        return $this->error_code === null ? null
            : (string) __('flipbook::'.$this->error_code, $this->error_details ?? []);
    }

    /** Where a file made from this version is kept. The same name each time, so a retry replaces it. */
    public function pathFor(string $file): string
    {
        $folder = trim((string) config('flipbook.storage.folder'), '/');

        return ltrim("$folder/{$this->publication_id}/{$this->number}/$file", '/');
    }
}
