<?php

declare(strict_types=1);

namespace FlipbookKit\Uploads;

/** How much PHP accepts in one request. */
final class PartSize
{
    /** Smaller parts would make very many requests. */
    public const LEAST = 64 * 1024;

    /** Room for the other fields of the form that carries a part. */
    private const FORM = 8 * 1024;

    /** @param array<string, string> $ini settings to use in place of the real ones */
    public static function phpLimit(array $ini = []): int
    {
        $bytes = static fn (string $name): int => ini_parse_quantity($ini[$name] ?? (string) ini_get($name));
        $post = $bytes('post_max_size');

        // A post_max_size of 0 means no limit.
        return $post > 0 ? min($bytes('upload_max_filesize'), $post) : $bytes('upload_max_filesize');
    }

    /** @param int|null $wanted what the browser asks for, after a proxy refused a larger part */
    public static function choose(int $configured, ?int $wanted = null): int
    {
        return max(self::LEAST, min($configured, self::phpLimit() - self::FORM, $wanted ?? PHP_INT_MAX));
    }
}
