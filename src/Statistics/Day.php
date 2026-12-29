<?php

declare(strict_types=1);

namespace FlipbookKit\Statistics;

use Carbon\CarbonImmutable;

/** Days as the site counts them, in its own time zone (app.timezone). */
final class Day
{
    /** @param int|null $time in Unix seconds */
    public static function of(?int $time = null): string
    {
        return CarbonImmutable::createFromTimestamp($time ?? now()->getTimestamp(), (string) config('app.timezone'))->format('Y-m-d');
    }

    public static function today(): string
    {
        return self::of();
    }

    public static function ago(int $days): string
    {
        // From noon, as days with a change of the clock are longer or shorter.
        return CarbonImmutable::parse(self::today().' 12:00', 'UTC')->subDays($days)->format('Y-m-d');
    }
}
