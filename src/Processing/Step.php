<?php

declare(strict_types=1);

namespace FlipbookKit\Processing;

/** The steps between an upload and a readable publication, in order. */
enum Step: string
{
    case Check = 'check';

    /** Before Compress, and from the original: compression changes the text. */
    case Text = 'text';
    case Compress = 'compress';
    case Cover = 'cover';
    case Share = 'share';

    public function next(): ?self
    {
        return match ($this) {
            self::Check => self::Text,
            self::Text => self::Compress,
            self::Compress => self::Cover,
            self::Cover => self::Share,
            self::Share => null,
        };
    }

    /** Progress, in percent, when this step starts. */
    public function startsAt(): int
    {
        return match ($this) {
            self::Check => 0,
            self::Text => 5,
            self::Compress => 45,
            self::Cover => 85,
            self::Share => 95,
        };
    }

    /** Whether a publication can do without this step. */
    public function optional(): bool
    {
        return $this !== self::Check;
    }
}
