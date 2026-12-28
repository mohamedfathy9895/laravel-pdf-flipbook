<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

use FlipbookKit\Extraction\PageText;
use FlipbookKit\Extraction\PlainText;
use FlipbookKit\Extraction\TextQuality;
use FlipbookKit\Extraction\Word;
use Illuminate\Database\Eloquent\Model;

/**
 * The text of one page, with the place of each word, in reading order.
 *
 * @property int $version_id
 * @property int $number
 * @property float $width in points
 * @property float $height in points
 * @property TextQuality $quality
 * @property string $text
 * @property string $search the text as it is compared: see PlainText. Empty when it cannot be trusted
 * @property list<list<array{string, float, float, float, float}>> $lines
 */
final class Page extends Model
{
    public $timestamps = false;

    protected $table = 'flipbook_pages';

    protected $fillable = ['version_id', 'number', 'width', 'height', 'quality', 'text', 'search', 'lines'];

    protected $casts = [
        'number' => 'integer', 'width' => 'float', 'height' => 'float',
        'quality' => TextQuality::class, 'lines' => 'array',
    ];

    /** Saves a page, replacing it when it was saved before. */
    public static function store(Version $version, PageText $page): self
    {
        // Damaged fonts can yield NUL, which PostgreSQL refuses.
        $clean = static fn (string $text): string => str_replace("\0", "\u{FFFD}", $text);

        return self::query()->updateOrCreate(['version_id' => $version->id, 'number' => $page->number], [
            'width' => $page->width,
            'height' => $page->height,
            'quality' => $page->quality,
            'text' => $clean($page->text()),
            'search' => $page->quality->searchable() ? PlainText::of($page->text()) : '',
            'lines' => array_map(static fn (array $line): array => array_map(static fn (Word $w): array => [
                $clean($w->text), round($w->left, 2), round($w->top, 2), round($w->right, 2), round($w->bottom, 2),
            ], $line), $page->lines),
        ]);
    }

    /** @return list<list<Word>> */
    public function words(): array
    {
        return array_map(static fn (array $line): array => array_map(
            static fn (array $w): Word => new Word($w[0], (float) $w[1], (float) $w[2], (float) $w[3], (float) $w[4]), $line,
        ), $this->lines);
    }
}
