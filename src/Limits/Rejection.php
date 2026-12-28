<?php

declare(strict_types=1);

namespace FlipbookKit\Limits;

/** Why an upload was refused. The messages are in lang/<locale>/rejections.php. */
enum Rejection: string
{
    case Empty = 'empty';
    case TooLarge = 'too_large';
    case NotAPdf = 'not_a_pdf';
    case NotAVideo = 'not_a_video';
    case Damaged = 'damaged';
    case Encrypted = 'encrypted';
    case TooManyPages = 'too_many_pages';
}
