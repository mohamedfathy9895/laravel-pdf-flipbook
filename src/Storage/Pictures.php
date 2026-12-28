<?php

declare(strict_types=1);

namespace FlipbookKit\Storage;

use FlipbookKit\Models\Article;
use FlipbookKit\Processing\ShareImage;
use FlipbookKit\Processing\WorkFolder;
use Illuminate\Contracts\Filesystem\Factory;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/** Checks and stores pictures that come from the publisher's browser. */
final class Pictures
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    private const MAX_SIDE = 3000;

    public function __construct(private readonly Factory $disks) {}

    /**
     * Saves the picture and, where PHP can draw, the image for link previews.
     *
     * @return bool whether there is an image for link previews
     */
    public function save(string $disk, string $jpeg, string $path, string $sharePath): bool
    {
        $size = strlen($jpeg) > self::MAX_BYTES ? false : @getimagesizefromstring($jpeg);
        if ($size === false || $size[2] !== IMAGETYPE_JPEG || max($size[0], $size[1]) > self::MAX_SIDE) {
            throw new InvalidArgumentException('The picture must be a JPEG of at most 5 MB and 3000 pixels a side.');
        }
        $folder = new WorkFolder;
        try {
            file_put_contents($file = $folder->path('picture.jpg'), $jpeg);
            if ($drawn = ShareImage::available()) {
                // First, because it also shows that the image can be read.
                try {
                    ShareImage::make($file, $share = $folder->path('share.jpg'));
                } catch (RuntimeException $e) {
                    throw new InvalidArgumentException('The picture cannot be read.', previous: $e);
                }
                $folder->save($this->disks->disk($disk), $share, $sharePath);
            }
            $folder->save($this->disks->disk($disk), $file, $path);
        } finally {
            $folder->remove();
        }

        return $drawn;
    }

    /** Gives an article a picture, in place of the one it had. */
    public function forArticle(Article $article, string $jpeg): void
    {
        $disk = (string) config('flipbook.storage.disk');
        // A new name each time: the old picture may still be on its way to somebody.
        $path = ltrim(trim((string) config('flipbook.storage.folder'), '/')."/{$article->publication_id}/articles/{$article->id}-".bin2hex(random_bytes(6)), '/');
        $drawn = $this->save($disk, $jpeg, "$path.jpg", "$path-share.jpg");
        $old = clone $article;
        $article->forceFill(['image_disk' => $disk, 'image_path' => "$path.jpg", 'share_path' => $drawn ? "$path-share.jpg" : null])->save();
        $this->remove($old);
    }

    /** A disk that does not answer is reported, but stops nothing. */
    public function remove(Article $article): void
    {
        $paths = array_values(array_filter([$article->image_path, $article->share_path]));
        try {
            $paths === [] || $this->disks->disk($article->image_disk)->delete($paths);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
