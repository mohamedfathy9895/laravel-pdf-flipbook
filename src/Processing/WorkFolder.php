<?php

declare(strict_types=1);

namespace FlipbookKit\Processing;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\LocalFilesystemAdapter;
use RuntimeException;

/** A private temporary folder for one step. Programs need real files, whatever the disk is. */
final class WorkFolder
{
    private readonly string $folder;

    public function __construct()
    {
        $this->folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'flipbook-work-'.bin2hex(random_bytes(8));
        if (! @mkdir($this->folder, 0700)) {
            throw new RuntimeException('The temporary folder cannot be written.');
        }
    }

    /** Removes the folders of runs that were killed. No run takes a day. */
    public static function clean(): int
    {
        $count = 0;
        foreach (glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'flipbook-work-*', GLOB_ONLYDIR) ?: [] as $folder) {
            if (is_link($folder) || ! preg_match('/flipbook-work-[0-9a-f]{16}$/D', $folder) || (int) @filemtime($folder) > time() - 86400) {
                continue;
            }
            array_map(static fn (string $file): bool => @unlink($file), glob($folder.DIRECTORY_SEPARATOR.'*') ?: []);
            $count += (int) @rmdir($folder);
        }

        return $count;
    }

    public function path(string $name): string
    {
        return $this->folder.DIRECTORY_SEPARATOR.$name;
    }

    /** The file itself on a local disk, a temporary copy of it on any other. Never change it. */
    public function open(Filesystem $disk, string $path): string
    {
        if (! $disk->exists($path)) {
            throw new StepFailed('missing', "Not on the disk: $path");
        }
        if ($disk instanceof LocalFilesystemAdapter) {
            return $disk->path($path);
        }

        $copy = $this->path('source-'.basename($path));
        $from = $disk->readStream($path);
        $to = fopen($copy, 'wb');
        if (! is_resource($from) || $to === false) {
            throw new RuntimeException("Cannot be read from the disk: $path");
        }
        try {
            if (stream_copy_to_stream($from, $to) !== $disk->size($path)) {
                throw new RuntimeException("Only part of the file could be read: $path");
            }
        } finally {
            fclose($from);
            fclose($to);
        }

        return $copy;
    }

    public function save(Filesystem $disk, string $file, string $path): string
    {
        $stream = fopen($file, 'rb');
        try {
            if ($stream === false || $disk->put($path, $stream) === false) {
                throw new RuntimeException("Cannot be written to the disk: $path");
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return $path;
    }

    public function remove(): void
    {
        array_map('unlink', glob($this->folder.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->folder);
    }
}
