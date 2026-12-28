<?php

declare(strict_types=1);

namespace FlipbookKit\Events;

use FlipbookKit\Models\Version;

/** A version is ready to be read. */
final readonly class PublicationProcessed
{
    public function __construct(public Version $version) {}
}
