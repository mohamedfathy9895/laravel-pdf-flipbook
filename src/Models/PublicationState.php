<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

enum PublicationState: string
{
    /** Only publishers see it. */
    case Draft = 'draft';
    /** Published, but its time has not come. Worked out from the date, never stored. */
    case Scheduled = 'scheduled';
    case Published = 'published';
    /** For the people whom the site chooses: see FlipbookKit\Http\Access. */
    case Private = 'private';
}
