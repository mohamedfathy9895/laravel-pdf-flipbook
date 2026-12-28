<?php

declare(strict_types=1);

namespace FlipbookKit\Compression;

interface Compressor
{
    public function available(): bool;

    /**
     * Writes a smaller copy of $source to $target. When the outcome is anything
     * but Compressed, $target does not exist and the original is to be used.
     */
    public function compress(string $source, string $target): Result;
}
