<?php

declare(strict_types=1);

namespace FlipbookKit\Processing;

use FlipbookKit\Extraction\PageText;
use FlipbookKit\Extraction\PopplerExtractor;
use FlipbookKit\Extraction\ReadingOrder;
use FlipbookKit\Extraction\TextQuality;
use FlipbookKit\Extraction\Word;
use FlipbookKit\Limits\PageCounter;
use FlipbookKit\Limits\PdfInspector;
use FlipbookKit\Limits\PdfRejected;
use FlipbookKit\Models\Page;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Version;
use FlipbookKit\Models\VersionStatus;
use Illuminate\Contracts\Filesystem\Factory;
use InvalidArgumentException;

/**
 * Takes the page count, text and cover from the publisher's browser, where the
 * server has no program to make them. What the server made itself is never
 * replaced. Bad input raises InvalidArgumentException.
 *
 * Anyone who can call this can set the text of the publication: let only its
 * publisher in.
 */
final class BrowserSupplied
{
    private const MAX_WORDS = 20_000;

    private const MAX_COVER_BYTES = 5 * 1024 * 1024;

    private const MAX_COVER_SIDE = 3000;

    public function __construct(
        private readonly Factory $disks,
        private readonly PdfInspector $inspector,
        private readonly PageCounter $counter,
        private readonly PopplerExtractor $extractor,
        private readonly CoverRenderer $covers,
        private readonly ReadingOrder $order,
    ) {}

    /** @return list<string> what the browser should send: "page_count", "text", "cover" */
    public function wanted(Version $version): array
    {
        $version = $version->refresh();
        // Once a version is ready the server will not try again, for whatever reason it has no result.
        $done = $version->status === VersionStatus::Ready;
        $wanted = [];
        if ($version->page_count === null && ($done || ! $this->counter->available())) {
            $wanted[] = 'page_count';
        }
        $complete = $version->page_count !== null && $version->pages()->count() >= $version->page_count;
        if ($version->text_source !== 'server' && ! ($version->text_source === 'browser' && $complete) && ($done || ! $this->extractor->available())) {
            $wanted[] = 'text';
        }
        if ($version->cover_path === null && ($done || ! $this->covers->available())) {
            $wanted[] = 'cover';
        }

        return $wanted;
    }

    /** @throws PdfRejected when the PDF has too many pages; the version has then failed */
    public function pageCount(Version $version, int $pages): bool
    {
        if ($pages < 1) {
            throw new InvalidArgumentException('A PDF has at least one page.');
        }
        if (! in_array('page_count', $this->wanted($version), true)) {
            return false;
        }
        try {
            $this->inspector->checkPages($pages);
        } catch (PdfRejected $e) {
            // The count is kept, so that a retry fails in the same way.
            $version->forceFill([
                'page_count' => $pages, 'status' => VersionStatus::Failed, 'step' => Step::Check,
                'claim' => null, 'claimed_until' => null,
                'error_code' => 'rejections.'.$e->reason->value, 'error_details' => $e->details,
            ])->save();
            Publication::query()->whereKey($version->publication_id)->where('current_version_id', $version->id)
                ->update(['current_version_id' => null]);
            throw $e;
        }

        return Version::query()->whereKey($version->id)->whereNull('page_count')->update(['page_count' => $pages]) === 1;
    }

    /**
     * Saves the text of one page.
     *
     * @param  array<mixed>  $words lists of text, left, top, right, bottom, in points from the top left corner
     */
    public function page(Version $version, int $number, float $width, float $height, array $words): bool
    {
        $last = $version->refresh()->page_count;
        if ($last !== null && $number > $last) {
            throw new InvalidArgumentException('There is no such page.');
        }
        if ($number < 1 || ! $this->fits($width, 1) || ! $this->fits($height, 1) || count($words) > self::MAX_WORDS) {
            throw new InvalidArgumentException('The page is not valid.');
        }
        $this->inspector->checkPages($number);
        $list = [];
        foreach ($words as $word) {
            $list[] = $this->word($word);
        }
        // Sending a page again is fine: a lost answer makes the browser repeat it.
        if ($version->text_source !== 'browser' && ! in_array('text', $this->wanted($version), true)) {
            return false;
        }

        $all = implode(' ', array_map(static fn (Word $w): string => $w->text, $list));
        Page::store($version, new PageText($number, $width, $height, $this->order->lines($list), TextQuality::of($all)));
        Version::query()->whereKey($version->id)->whereNull('text_source')->update(['text_source' => 'browser']);

        return true;
    }

    /** @param string $jpeg the content of the image */
    public function cover(Version $version, string $jpeg): bool
    {
        $size = strlen($jpeg) > self::MAX_COVER_BYTES ? false : @getimagesizefromstring($jpeg);
        if ($size === false || $size[2] !== IMAGETYPE_JPEG || max($size[0], $size[1]) > self::MAX_COVER_SIDE) {
            throw new InvalidArgumentException('The cover must be a JPEG of at most 5 MB and 3000 pixels a side.');
        }
        if (! in_array('cover', $this->wanted($version), true)) {
            return false;
        }

        $disk = $this->disks->disk($version->disk);
        $folder = new WorkFolder;
        try {
            file_put_contents($file = $folder->path('cover.jpg'), $jpeg);
            $changes = [];
            if (ShareImage::available()) {
                // First, because it also shows that the image can be read.
                try {
                    ShareImage::make($file, $share = $folder->path('share.jpg'));
                } catch (\RuntimeException $e) {
                    throw new InvalidArgumentException('The cover cannot be read.', previous: $e);
                }
                $changes['share_path'] = $folder->save($disk, $share, $version->pathFor('share.jpg'));
            }
            $changes['cover_path'] = $folder->save($disk, $file, $version->pathFor('cover.jpg'));
        } finally {
            $folder->remove();
        }
        Version::query()->whereKey($version->id)->update($changes);

        return true;
    }

    private function word(mixed $word): Word
    {
        if (! is_array($word) || count($word) !== 5 || ! array_is_list($word) || ! is_string($word[0])
            || ! mb_check_encoding($word[0], 'UTF-8') || mb_strlen($word[0]) > 1000) {
            throw new InvalidArgumentException('A word is not valid.');
        }
        foreach ([1, 2, 3, 4] as $i) {
            if (! is_int($word[$i]) && ! is_float($word[$i]) || ! $this->fits((float) $word[$i], -20_000)) {
                throw new InvalidArgumentException('The place of a word is not valid.');
            }
        }

        return new Word($word[0], (float) $word[1], (float) $word[2], (float) $word[3], (float) $word[4]);
    }

    /** PDF pages are at most 14,400 points wide, unless they use larger units. */
    private function fits(float $value, float $least): bool
    {
        return is_finite($value) && $value >= $least && $value <= 20_000;
    }
}
