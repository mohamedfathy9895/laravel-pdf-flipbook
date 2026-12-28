<?php

declare(strict_types=1);

namespace FlipbookKit\Storage;

use FlipbookKit\Models\Version;
use Illuminate\Contracts\Filesystem\Factory;
use Throwable;

/** Removes the files of deleted versions. */
final class VersionFiles
{
    public function __construct(private readonly Factory $disks) {}

    /** A disk that does not answer is reported, but does not undo the deletion. */
    public function remove(Version $version): void
    {
        try {
            $disk = $this->disks->disk($version->disk);
            $disk->deleteDirectory(dirname($version->pathFor('web.pdf')));
            // A PDF from elsewhere, which the site handed over itself, is not ours to delete.
            $folder = trim((string) config('flipbook.storage.folder'), '/');
            if (str_starts_with($version->original_path, ltrim("$folder/originals/", '/'))) {
                $disk->delete($version->original_path);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
