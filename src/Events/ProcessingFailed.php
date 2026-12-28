<?php

declare(strict_types=1);

namespace FlipbookKit\Events;

use FlipbookKit\Models\Version;

/** A step failed. See $version->step and $version->errorMessage(). */
final readonly class ProcessingFailed
{
    public function __construct(public Version $version) {}
}
