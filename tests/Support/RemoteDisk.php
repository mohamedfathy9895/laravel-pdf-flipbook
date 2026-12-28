<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Support;

use Illuminate\Filesystem\FilesystemAdapter;
use League\Flysystem\Config;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToWriteFile;

/** A disk whose files have no local path, as with S3. It can refuse to read, or to save a file. */
final class RemoteDisk extends LocalFilesystemAdapter
{
    public string $refuse = '';

    public bool $unreadable = false;

    public static function make(string $folder): array
    {
        $adapter = new self($folder);

        return [$adapter, new FilesystemAdapter(new Filesystem($adapter), $adapter, [])];
    }

    public function readStream(string $path)
    {
        return $this->unreadable ? throw UnableToReadFile::fromLocation($path, 'refused by the test') : parent::readStream($path);
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        if ($this->refuse !== '' && basename($path) === $this->refuse) {
            throw UnableToWriteFile::atLocation($path, 'refused by the test');
        }
        parent::writeStream($path, $contents, $config);
    }
}
