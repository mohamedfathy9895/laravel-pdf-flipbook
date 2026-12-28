<?php

declare(strict_types=1);

namespace FlipbookKit\Uploads;

/** Why a part or an upload was not accepted. The messages are in lang/<locale>/uploads.php. */
enum Refusal: string
{
    case PartTooLarge = 'part_too_large';
    case PartDamaged = 'part_damaged';
    case Incomplete = 'incomplete';
    case Busy = 'busy';
    case FileDamaged = 'file_damaged';
    case PublicationGone = 'publication_gone';

    /** The HTTP status. */
    public function status(): int
    {
        return match ($this) {
            self::PartTooLarge => 413,
            self::PartDamaged, self::FileDamaged => 422,
            self::Incomplete, self::Busy => 409,
            self::PublicationGone => 410,
        };
    }
}
