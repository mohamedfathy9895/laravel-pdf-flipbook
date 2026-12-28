<?php

declare(strict_types=1);

namespace FlipbookKit\Compression;

/** Used where no compression tool is installed: every PDF is kept as uploaded. */
final class NullCompressor implements Compressor
{
    public function available(): bool
    {
        return false;
    }

    public function compress(string $source, string $target): Result
    {
        $size = (int) filesize($source);

        return new Result(Outcome::ToolMissing, $size, $size);
    }
}
