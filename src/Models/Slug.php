<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

use Illuminate\Support\Str;

/** The part of an address that stands for a name. */
final class Slug
{
    /**
     * Keeps Arabic and other letters, which browsers show as they are.
     *
     * @param callable(string): bool $taken
     */
    public static function free(string $from, string $otherwise, callable $taken): string
    {
        $base = Str::limit(Str::slug($from, language: null), 200, '');
        $base = $base !== '' ? $base : $otherwise;
        for ($slug = $base, $i = 2; $taken($slug); $i++) {
            $slug = "$base-$i";
        }

        return $slug;
    }
}
