<?php

declare(strict_types=1);

namespace FlipbookKit\Events;

use FlipbookKit\Models\Publication;

/**
 * The publisher published it, or gave it another date. Nothing runs when a
 * scheduled date arrives: $publication->published_at may be in the future, and
 * its PDF may still be processed.
 */
final readonly class PublicationPublished
{
    public function __construct(public Publication $publication) {}
}
